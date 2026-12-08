<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class AiPlan extends Model
{
    use BelongsToOrganization;

    public const STATUSES = [
        'generating' => 'AI đang lập kế hoạch',
        'pending_approval' => 'Chờ duyệt',
        'changes_requested' => 'Đang chỉnh sửa',
        'approved' => 'Đã duyệt',
        'rejected' => 'Từ chối',
        'failed' => 'Lỗi',
    ];

    protected $fillable = [
        'organization_id',
        'campaign_id', 'title', 'input', 'status', 'current_version',
        'idempotency_key', 'requested_by', 'tasks_created_at',
    ];

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'tasks_created_at' => 'datetime',
            'current_version' => 'integer',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AiPlanVersion::class)->orderByDesc('version');
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(AiPlanVersion::class)->ofMany('version', 'max');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AiRun::class)->latest('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'subject');
    }

    public function latestApproval(): ?Approval
    {
        return $this->approvals()->latest('id')->first();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isEditable(): bool
    {
        return $this->status === 'pending_approval';
    }
}
