<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use BelongsToOrganization, SoftDeletes;

    public const STATUSES = [
        'backlog' => 'Backlog',
        'todo' => 'Cần làm',
        'in_progress' => 'Đang thực hiện',
        'review' => 'Chờ kiểm tra',
        'done' => 'Hoàn thành',
        'blocked' => 'Bị chặn',
        'cancelled' => 'Đã hủy',
    ];

    /** Quy tắc chuyển trạng thái (TASK_MANAGEMENT.md §3, PLAN §4.4). */
    public const TRANSITIONS = [
        'backlog' => ['todo', 'cancelled'],
        'todo' => ['in_progress', 'blocked', 'cancelled'],
        'in_progress' => ['review', 'blocked', 'cancelled'],
        'review' => ['done', 'in_progress'],
        'blocked' => ['todo', 'in_progress'],
        'done' => [],
        'cancelled' => [],
    ];

    public const PRIORITIES = [
        'low' => 'Thấp',
        'normal' => 'Bình thường',
        'high' => 'Cao',
        'urgent' => 'Khẩn cấp',
    ];

    protected $fillable = [
        'organization_id',
        'campaign_id', 'parent_id', 'ai_plan_id', 'title', 'description',
        'assignee_type', 'assignee_id', 'priority', 'status', 'due_at',
        'estimated_minutes', 'requires_deliverable', 'result_summary', 'result_url',
        'blocked_reason', 'source', 'created_by', 'execution_status', 'deliverable_version',
    ];

    public const EXECUTION_STATUSES = [
        'running' => 'Agent đang thực hiện',
        'awaiting_review' => 'Chờ nghiệm thu kết quả',
        'accepted' => 'Đã nghiệm thu',
        'failed' => 'Agent thực hiện lỗi',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'requires_deliverable' => 'boolean',
            'estimated_minutes' => 'integer',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AiPlan::class, 'ai_plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(TaskHistory::class)->latest('id');
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(TaskDeliverable::class)->orderByDesc('version');
    }

    public function latestDeliverable(): ?TaskDeliverable
    {
        return TaskDeliverable::where('task_id', $this->id)->orderByDesc('version')->first();
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AiRun::class)->latest('id');
    }

    public function executionLabel(): ?string
    {
        return self::EXECUTION_STATUSES[$this->execution_status] ?? null;
    }

    /** File đính kèm (thư viện file). */
    public function attachments(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(MediaAsset::class, 'attachable')->latest('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->latest('id');
    }

    public function assigneeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function assigneeAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'assignee_id');
    }

    public function assigneeName(): ?string
    {
        return match ($this->assignee_type) {
            'user' => $this->assigneeUser?->name,
            'agent' => $this->assigneeAgent ? '🤖 '.$this->assigneeAgent->name : null,
            default => null,
        };
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isAssignedTo(User $user): bool
    {
        return $this->assignee_type === 'user' && (int) $this->assignee_id === $user->id;
    }

    public function isOverdue(): bool
    {
        return $this->due_at && $this->due_at->isPast() && ! in_array($this->status, ['done', 'cancelled'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? $this->priority;
    }

    /** Giới hạn theo phạm vi quyền: không có tasks.view_all thì chỉ thấy việc được giao/tự tạo. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasPermission('tasks.view_all')) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where(fn ($q) => $q->where('assignee_type', 'user')->where('assignee_id', $user->id))
                ->orWhere('created_by', $user->id);
        });
    }
}
