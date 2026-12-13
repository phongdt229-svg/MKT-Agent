<?php

namespace App\Services\Studio;

use App\Exceptions\BusinessRuleException;
use App\Models\Campaign;
use App\Models\PostMetric;
use App\Models\SocialPost;
use App\Models\VideoProject;
use App\Services\AuditLogger;
use App\Services\Marketing\CampaignPerformance;

/** Fanpage "đăng tay": người dùng tự đăng lên Facebook rồi xác nhận lại trong app. */
class ManualPublishService
{
    public function markPublished(SocialPost|VideoProject $item, ?string $url): void
    {
        // đổi trạng thái có điều kiện: bấm 2 lần không ghi đè thời điểm đăng
        $claimed = $item->newQuery()->whereKey($item->getKey())->where('status', 'awaiting_manual')
            ->update(['status' => 'published', 'post_url' => $url, 'published_at' => now(), 'last_error' => null]);
        if (! $claimed) {
            throw new BusinessRuleException('Chỉ đánh dấu được bài đang chờ đăng tay.', 'NOT_AWAITING_MANUAL', 409);
        }
        AuditLogger::log($item instanceof SocialPost ? 'post.published_manually' : 'video.published_manually', $item, ['url' => $url]);
    }

    /**
     * Số liệu người dùng đọc trên Facebook rồi nhập lại. Chỉ cho bài đăng tay (không có post_id);
     * bài đăng qua API lấy số liệu tự động.
     *
     * @param  array<string, int>  $numbers
     */
    public function saveMetrics(SocialPost|VideoProject $item, array $numbers): void
    {
        if ($item->status !== 'published' || $item->post_id) {
            throw new BusinessRuleException('Chỉ nhập tay số liệu cho bài đã đăng tay.', 'NOT_MANUAL_POST', 409);
        }
        $data = [];
        foreach (PostMetric::COUNTERS as $key) {
            $data[$key] = (int) ($numbers[$key] ?? 0);
        }
        PostMetric::withoutGlobalScopes()->create($data + [
            'organization_id' => $item->organization_id, 'campaign_id' => $item->campaign_id,
            $item instanceof SocialPost ? 'social_post_id' : 'video_project_id' => $item->id,
            'captured_at' => now(), 'source' => 'manual',
        ]);
        $item->forceFill(['metrics' => $data + ['source' => 'manual'], 'metrics_synced_at' => now(), 'metrics_error' => null])->save();
        AuditLogger::log($item instanceof SocialPost ? 'post.metrics_entered' : 'video.metrics_entered', $item, $data);

        if ($item->campaign_id && ($campaign = Campaign::withoutGlobalScopes()->find($item->campaign_id))) {
            CampaignPerformance::checkAchievements($campaign);
        }
    }
}
