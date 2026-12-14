<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mẫu video: yêu cầu hay dùng (brief, thời lượng, fanpage…) để tạo video nhanh hoặc hàng loạt. */
class VideoTemplate extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'name', 'title', 'brief', 'tone', 'duration_seconds',
        'social_account_id', 'campaign_id', 'used_count', 'created_by',
    ];

    protected function casts(): array
    {
        return ['duration_seconds' => 'integer'];
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** Dữ liệu để điền sẵn form tạo video. */
    public function formData(): array
    {
        return [
            'title' => $this->title, 'brief' => $this->brief, 'tone' => $this->tone,
            'duration_seconds' => $this->duration_seconds,
            'social_account_id' => $this->social_account_id, 'campaign_id' => $this->campaign_id,
        ];
    }
}
