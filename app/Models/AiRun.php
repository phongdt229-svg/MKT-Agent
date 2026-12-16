<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\AiBudget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiRun extends Model
{
    use BelongsToOrganization;

    public const STATUSES = [
        'queued' => 'Đang chờ',
        'running' => 'Đang chạy',
        'succeeded' => 'Thành công',
        'failed' => 'Thất bại',
        'cancelled' => 'Đã hủy',
        'timeout' => 'Quá thời gian',
    ];

    public const TYPES = [
        'plan_generation' => 'Lập kế hoạch',
        'plan_revision' => 'Chỉnh sửa kế hoạch',
        'video_script' => 'Viết kịch bản video',
        'video_script_revision' => 'Viết lại kịch bản video',
        'task_execution' => 'Agent thực hiện nhiệm vụ',
        'task_revision' => 'Agent làm lại nhiệm vụ',
        'post_caption' => 'Viết caption bài đăng',
        'agent_draft' => 'Soạn cấu hình Agent mới',
    ];

    protected $fillable = [
        'uuid', 'organization_id', 'type', 'campaign_id', 'ai_plan_id', 'video_project_id', 'social_post_id', 'task_id', 'agent_id', 'agent_version',
        'provider_id', 'model', 'input_summary', 'output', 'status', 'error_code', 'error_message',
        'input_tokens', 'output_tokens', 'estimated_cost', 'currency', 'requested_by',
        'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'input_summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'estimated_cost' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (AiRun $run) => $run->uuid ??= (string) Str::uuid());
        // Ghi nhận chi phí → kiểm tra ngưỡng cảnh báo ngân sách tháng
        static::saved(function (AiRun $run) {
            if ($run->wasChanged('estimated_cost') && (float) $run->estimated_cost > 0) {
                rescue(fn () => AiBudget::checkAlerts($run->organization_id));
            }
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AiPlan::class, 'ai_plan_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    public function videoProject(): BelongsTo
    {
        return $this->belongsTo(VideoProject::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['succeeded', 'failed', 'cancelled', 'timeout'], true);
    }

    public function durationSeconds(): ?float
    {
        return $this->started_at && $this->finished_at
            ? round($this->started_at->diffInMilliseconds($this->finished_at) / 1000, 1)
            : null;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
