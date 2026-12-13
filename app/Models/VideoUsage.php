<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\AiBudget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một đoạn video đã được dịch vụ làm phim AI tạo (và tính phí). Dùng cho báo cáo chi phí. */
class VideoUsage extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id', 'video_project_id', 'campaign_id', 'requested_by',
        'provider', 'model', 'resolution', 'scene', 'seconds', 'cost_usd', 'meta', 'created_at',
    ];

    protected function casts(): array
    {
        return ['meta' => 'array', 'seconds' => 'integer', 'cost_usd' => 'float'];
    }

    protected static function booted(): void
    {
        static::created(fn (VideoUsage $u) => rescue(fn () => AiBudget::checkAlerts($u->organization_id)));
    }

    public function videoProject(): BelongsTo
    {
        return $this->belongsTo(VideoProject::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
