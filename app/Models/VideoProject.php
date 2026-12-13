<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Một video Marketing đi qua 3 khâu: viết kịch bản → làm phim AI → đăng fanpage (sau khi duyệt).
 */
class VideoProject extends Model
{
    use BelongsToOrganization;

    public const STATUSES = [
        'draft' => 'Nháp',
        'scripting' => 'AI đang viết kịch bản',
        'script_ready' => 'Kịch bản sẵn sàng',
        'rendering' => 'AI đang làm phim',
        'pending_approval' => 'Chờ duyệt đăng',
        'changes_requested' => 'Cần chỉnh sửa',
        'scheduled' => 'Đã duyệt · hẹn giờ đăng',
        'publishing' => 'Đang đăng fanpage',
        'awaiting_manual' => 'Đã duyệt · chờ đăng tay',
        'published' => 'Đã đăng',
        'publish_failed' => 'Đăng thất bại',
        'rejected' => 'Từ chối',
        'failed' => 'Lỗi',
    ];

    /** Trạng thái đang có tiến trình chạy nền (trang tự làm mới). */
    public const BUSY = ['scripting', 'rendering', 'publishing'];

    /** Trạng thái cho phép sửa kịch bản/caption. */
    public const EDITABLE = ['script_ready', 'changes_requested', 'pending_approval'];

    protected $fillable = [
        'organization_id', 'campaign_id', 'social_account_id', 'title', 'brief', 'tone',
        'duration_seconds', 'aspect_ratio', 'auto_render', 'status', 'script', 'caption', 'hashtags',
        'script_version', 'script_source', 'video_provider', 'video_job_ref', 'video_url', 'video_is_mock', 'video_clips', 'video_cost_usd',
        'render_attempts', 'render_started_at', 'rendered_at', 'post_id', 'post_url', 'published_at',
        'last_error', 'requested_by',
        'scheduled_at', 'metrics', 'metrics_synced_at', 'metrics_error',
    ];

    protected $attributes = [
        'status' => 'draft',
        'aspect_ratio' => '16:9',
        'duration_seconds' => 120,
        'auto_render' => true,
        'script_version' => 0,
        'video_is_mock' => false,
        'render_attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'metrics' => 'array',
            'metrics_synced_at' => 'datetime',
            'script' => 'array',
            'hashtags' => 'array',
            'auto_render' => 'boolean',
            'video_is_mock' => 'boolean',
            'video_clips' => 'array',
            'video_cost_usd' => 'decimal:4',
            'render_started_at' => 'datetime',
            'rendered_at' => 'datetime',
            'published_at' => 'datetime',
            'scheduled_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AiRun::class)->latest('id');
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'subject');
    }

    public function latestApproval(): ?Approval
    {
        return $this->approvals()->latest('id')->first();
    }

    public static function aspectLabel(?string $ratio): string
    {
        return $ratio === '9:16' ? 'Dọc 9:16' : 'Ngang 16:9';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isBusy(): bool
    {
        return in_array($this->status, self::BUSY, true);
    }

    public function isEditable(): bool
    {
        return $this->script && in_array($this->status, self::EDITABLE, true);
    }

    public function canRender(): bool
    {
        return $this->script && in_array($this->status, ['script_ready', 'changes_requested'], true);
    }

    public function hasVideo(): bool
    {
        return $this->rendered_at !== null;
    }

    /** Caption đầy đủ dùng khi đăng: caption + hashtag. */
    public function fullCaption(): string
    {
        $tags = implode(' ', $this->hashtags ?? []);

        return trim(trim((string) $this->caption)."\n\n".$tags);
    }

    /** Bước hiện tại trên thanh tiến trình: 1 kịch bản, 2 làm phim, 3 duyệt, 4 đăng. */
    public function stepIndex(): int
    {
        return match ($this->status) {
            'draft', 'scripting', 'failed' => 1,
            'script_ready' => $this->hasVideo() ? 3 : 2,
            'rendering' => 2,
            'pending_approval', 'changes_requested', 'rejected' => 3,
            default => 4,
        };
    }
}
