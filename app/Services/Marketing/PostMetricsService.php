<?php

namespace App\Services\Marketing;

use App\Models\Campaign;
use App\Models\PostMetric;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\VideoProject;
use App\Services\Ai\ProviderException;

/** Đồng bộ số liệu bài đăng fanpage (lượt xem, tiếp cận, tương tác…) và cập nhật KPI chiến dịch. */
class PostMetricsService
{
    /** Chỉ theo dõi bài đăng trong N ngày gần nhất. */
    public const TRACK_DAYS = 60;

    /** Không gọi lại Facebook cho cùng một bài trong khoảng này (phút). */
    public const MIN_INTERVAL = 50;

    public function fetcherFor(SocialAccount $account): MetricsFetcher
    {
        return $account->isLive() ? app(FacebookMetricsFetcher::class) : app(MockMetricsFetcher::class);
    }

    /**
     * Lấy số liệu mới cho một bài đã đăng. Trả về số liệu, hoặc null nếu lỗi (lỗi lưu ở metrics_error).
     *
     * @return array<string, mixed>|null
     */
    public function sync(VideoProject|SocialPost $video, bool $checkKpis = true): ?array
    {
        if ($video->status !== 'published' || ! $video->post_id) {
            return null;
        }
        $account = $video->social_account_id ? SocialAccount::withoutGlobalScopes()->find($video->social_account_id) : null;
        if (! $account) {
            $video->forceFill(['metrics_error' => 'Fanpage của bài đăng không còn tồn tại.'])->save();

            return null;
        }

        $fetcher = $this->fetcherFor($account);
        try {
            $data = $fetcher->fetch($account, $video);
        } catch (ProviderException $e) {
            $video->forceFill(['metrics_error' => $e->getMessage(), 'metrics_synced_at' => now()])->save();

            return null;
        }

        $warning = $data['warning'] ?? null;
        unset($data['warning']);
        PostMetric::withoutGlobalScopes()->create($data + [
            'organization_id' => $video->organization_id, 'campaign_id' => $video->campaign_id,
            self::foreignKey($video) => $video->id,
            'captured_at' => now(), 'source' => $fetcher->source(),
        ]);
        $video->forceFill(['metrics' => $data + ['source' => $fetcher->source()], 'metrics_synced_at' => now(), 'metrics_error' => $warning])->save();

        if ($checkKpis && $video->campaign_id && ($campaign = Campaign::withoutGlobalScopes()->find($video->campaign_id))) {
            CampaignPerformance::checkAchievements($campaign);
        }

        return $data;
    }

    /** Đồng bộ mọi bài tới hạn (chạy định kỳ). Trả về số bài đã cập nhật. */
    public function syncDue(): int
    {
        $count = 0;
        $campaigns = [];
        $due = fn (string $model) => $model::withoutGlobalScopes()
            ->where('status', 'published')->whereNotNull('post_id')
            ->where('published_at', '>=', now()->subDays(self::TRACK_DAYS))
            ->where(fn ($q) => $q->whereNull('metrics_synced_at')->orWhere('metrics_synced_at', '<=', now()->subMinutes(self::MIN_INTERVAL)))
            ->orderBy('metrics_synced_at')->limit(200)->get();
        $due(VideoProject::class)->concat($due(SocialPost::class))
            ->each(function (VideoProject|SocialPost $video) use (&$count, &$campaigns) {
                if ($this->sync($video, checkKpis: false) !== null) {
                    $count++;
                    if ($video->campaign_id) {
                        $campaigns[$video->campaign_id] = true;
                    }
                }
            });

        foreach (array_keys($campaigns) as $id) {
            if ($campaign = Campaign::withoutGlobalScopes()->find($id)) {
                CampaignPerformance::checkAchievements($campaign);
            }
        }

        return $count;
    }

    /** Chuỗi số liệu theo thời gian của một bài (cho biểu đồ nhỏ). @return list<array{t: string, views: int, engagements: int}> */
    public static function history(VideoProject|SocialPost $video, int $limit = 60): array
    {
        return PostMetric::withoutGlobalScopes()->where(self::foreignKey($video), $video->id)
            ->orderByDesc('captured_at')->limit($limit)->get()->reverse()->values()
            ->map(fn (PostMetric $m) => [
                't' => $m->captured_at->toIso8601String(),
                'views' => (int) $m->views,
                'engagements' => (int) ($m->reactions + $m->comments + $m->shares),
            ])->all();
    }

    private static function foreignKey(VideoProject|SocialPost $item): string
    {
        return $item instanceof SocialPost ? 'social_post_id' : 'video_project_id';
    }
}
