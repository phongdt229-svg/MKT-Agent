<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Bài đăng fanpage dạng chữ / 1 ảnh / album: AI gợi ý caption → người sửa → duyệt → đăng (hoặc hẹn giờ).
 */
class SocialPost extends Model
{
    use BelongsToOrganization;

    public const TYPES = ['text' => '📝 Chỉ chữ', 'photo' => '🖼️ 1 ảnh', 'album' => '🗂️ Album nhiều ảnh'];

    public const MAX_PHOTOS = 10;

    public const STATUSES = [
        'draft' => 'Nháp',
        'pending_approval' => 'Chờ duyệt đăng',
        'changes_requested' => 'Cần chỉnh sửa',
        'scheduled' => 'Đã duyệt · hẹn giờ đăng',
        'publishing' => 'Đang đăng fanpage',
        'awaiting_manual' => 'Đã duyệt · chờ đăng tay',
        'published' => 'Đã đăng',
        'publish_failed' => 'Đăng thất bại',
        'rejected' => 'Từ chối',
    ];

    /** Trạng thái được sửa nội dung. Sửa khi đang chờ duyệt → rút về nháp, phải gửi duyệt lại. */
    public const EDITABLE = ['draft', 'changes_requested', 'pending_approval'];

    protected $fillable = [
        'organization_id', 'campaign_id', 'social_account_id', 'created_by', 'title', 'type', 'brief',
        'message', 'hashtags', 'media_ids', 'variants', 'ai_status', 'status', 'version',
        'scheduled_at', 'published_at', 'post_id', 'post_url', 'last_error',
        'metrics', 'metrics_synced_at', 'metrics_error',
    ];

    protected $attributes = ['type' => 'text', 'status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array', 'media_ids' => 'array', 'variants' => 'array',
            'scheduled_at' => 'datetime', 'published_at' => 'datetime', 'version' => 'integer',
            'metrics' => 'array', 'metrics_synced_at' => 'datetime',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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

    /** Ảnh của bài theo đúng thứ tự đã chọn (bỏ qua ảnh đã bị xóa khỏi thư viện). */
    public function photos(): Collection
    {
        $ids = array_values(array_map('intval', $this->media_ids ?? []));
        if ($ids === []) {
            return new Collection;
        }
        $assets = MediaAsset::withoutGlobalScopes()->where('organization_id', $this->organization_id)
            ->whereIn('id', $ids)->where('kind', 'image')->get()->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn ($id) => $assets[$id] ?? null, $ids))));
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    public function isBusy(): bool
    {
        return $this->status === 'publishing' || $this->ai_status === 'running';
    }

    /** Nội dung đầy đủ khi đăng: caption + hashtag (không lặp hashtag đã có trong caption). */
    public function fullMessage(): string
    {
        return \App\Support\Hashtags::append($this->message, $this->hashtags);
    }
}
