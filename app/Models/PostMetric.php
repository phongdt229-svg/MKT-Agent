<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Một lần chụp số liệu của bài đăng fanpage. */
class PostMetric extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    /** Các chỉ số đếm được của một bài. */
    public const COUNTERS = ['views', 'reach', 'impressions', 'reactions', 'comments', 'shares', 'clicks'];

    protected $fillable = [
        'organization_id', 'video_project_id', 'social_post_id', 'campaign_id', 'captured_at',
        'views', 'reach', 'impressions', 'reactions', 'comments', 'shares', 'clicks', 'avg_watch_seconds', 'source',
    ];

    protected function casts(): array
    {
        return ['captured_at' => 'datetime', 'avg_watch_seconds' => 'float'];
    }

    public function video()
    {
        return $this->belongsTo(VideoProject::class, 'video_project_id');
    }

    public function socialPost()
    {
        return $this->belongsTo(SocialPost::class);
    }
}
