<?php

namespace App\Services\Marketing;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\VideoProject;
use App\Services\Ai\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Số liệu bài đăng trên fanpage qua Graph API:
 *  - video:  tương tác /{video-id}?fields=reactions,comments (pages_read_engagement);
 *            lượt xem / tiếp cận / thời gian xem /{video-id}/video_insights (read_insights)
 *  - bài chữ / ảnh / album: tương tác /{post-id}?fields=reactions,comments,shares;
 *            hiển thị / tiếp cận / click /{post-id}/insights (read_insights)
 * Thiếu quyền insights vẫn trả tương tác kèm cảnh báo. Token không bao giờ bị ghi vào log hay thông báo.
 */
class FacebookMetricsFetcher implements MetricsFetcher
{
    public const INSIGHTS = [
        'total_video_views', 'total_video_impressions', 'total_video_impressions_unique',
        'total_video_avg_time_watched', 'total_video_stories_by_action_type',
    ];

    public function source(): string
    {
        return 'facebook';
    }

    /** Chỉ số insights của bài thường (Meta có thể đổi tên theo phiên bản Graph API; thiếu chỉ số nào thì bỏ qua). */
    public const POST_INSIGHTS = ['post_impressions', 'post_impressions_unique', 'post_clicks', 'post_media_view'];

    public function fetch(SocialAccount $account, VideoProject|SocialPost $item): array
    {
        if (! $account->hasToken()) {
            throw new ProviderException('Fanpage chưa có Page Access Token.', 'MISSING_TOKEN');
        }
        if ($item instanceof SocialPost) {
            return $this->fetchPost($account, $item);
        }
        $video = $item;
        $id = rawurlencode((string) $video->post_id);

        $engagement = $this->get($account, $id, ['fields' => 'reactions.limit(0).summary(total_count),comments.limit(0).summary(total_count)']);
        $out = [
            'views' => 0, 'reach' => 0, 'impressions' => 0,
            'reactions' => (int) $engagement->json('reactions.summary.total_count', 0),
            'comments' => (int) $engagement->json('comments.summary.total_count', 0),
            'shares' => 0, 'clicks' => null, 'avg_watch_seconds' => null, 'warning' => null,
        ];

        try {
            $insights = $this->get($account, "{$id}/video_insights", ['metric' => implode(',', self::INSIGHTS), 'period' => 'lifetime']);
        } catch (ProviderException $e) {
            if ($e->errorCode === 'PERMISSION_DENIED') {
                $out['warning'] = 'Token thiếu quyền read_insights nên chỉ lấy được cảm xúc và bình luận (chưa có lượt xem / tiếp cận).';

                return $out;
            }
            throw $e;
        }

        foreach ((array) $insights->json('data', []) as $row) {
            $value = $row['values'][0]['value'] ?? 0;
            match ($row['name'] ?? '') {
                'total_video_views' => $out['views'] = (int) $value,
                'total_video_impressions' => $out['impressions'] = (int) $value,
                'total_video_impressions_unique' => $out['reach'] = (int) $value,
                'total_video_avg_time_watched' => $out['avg_watch_seconds'] = round(((float) $value) / 1000, 1),
                'total_video_stories_by_action_type' => $out['shares'] = (int) (is_array($value) ? ($value['share'] ?? 0) : 0),
                default => null,
            };
        }

        return $out;
    }

    private function fetchPost(SocialAccount $account, SocialPost $post): array
    {
        $id = rawurlencode((string) $post->post_id);
        $engagement = $this->get($account, $id, ['fields' => 'reactions.limit(0).summary(total_count),comments.limit(0).summary(total_count),shares']);
        $out = [
            'views' => 0, 'reach' => 0, 'impressions' => 0,
            'reactions' => (int) $engagement->json('reactions.summary.total_count', 0),
            'comments' => (int) $engagement->json('comments.summary.total_count', 0),
            'shares' => (int) $engagement->json('shares.count', 0),
            'clicks' => null, 'avg_watch_seconds' => null, 'warning' => null,
        ];

        try {
            $insights = $this->get($account, "{$id}/insights", ['metric' => implode(',', self::POST_INSIGHTS), 'period' => 'lifetime']);
        } catch (ProviderException $e) {
            if (in_array($e->errorCode, ['AUTHENTICATION_FAILED', 'RATE_LIMITED', 'CONNECTION_ERROR'], true)) {
                throw $e;
            }
            $out['warning'] = $e->errorCode === 'PERMISSION_DENIED'
                ? 'Token thiếu quyền read_insights nên chỉ lấy được cảm xúc, bình luận, chia sẻ (chưa có hiển thị / tiếp cận).'
                : 'Facebook chưa trả số hiển thị / tiếp cận cho bài này, mới có cảm xúc, bình luận, chia sẻ.';

            return $out;
        }

        $media = null;
        foreach ((array) $insights->json('data', []) as $row) {
            $value = (int) ($row['values'][0]['value'] ?? 0);
            match ($row['name'] ?? '') {
                'post_impressions' => $out['impressions'] = $value,
                'post_impressions_unique' => $out['reach'] = $value,
                'post_clicks' => $out['clicks'] = $value,
                'post_media_view' => $media = $value,
                default => null,
            };
        }
        // Bài ảnh / chữ không có "lượt xem video": dùng lượt xem nội dung nếu có, không thì số lần hiển thị
        $out['views'] = $media ?? $out['impressions'];

        return $out;
    }

    private function get(SocialAccount $account, string $path, array $query): Response
    {
        $url = rtrim(config('studio.facebook.graph_url'), '/').'/'.config('studio.facebook.graph_version').'/'.$path;
        try {
            $response = Http::withToken($account->access_token)->acceptJson()->timeout(30)->get($url, $query);
        } catch (ConnectionException) {
            throw new ProviderException('Không kết nối được tới Facebook để lấy số liệu.', 'CONNECTION_ERROR');
        }
        if ($response->failed()) {
            $error = (array) $response->json('error', []);
            $code = (int) ($error['code'] ?? 0);
            throw match (true) {
                $code === 190 => new ProviderException('Page Access Token không hợp lệ hoặc đã hết hạn.', 'AUTHENTICATION_FAILED'),
                in_array($code, [10, 200], true) || ($code > 200 && $code < 300) => new ProviderException('Token thiếu quyền đọc số liệu fanpage.', 'PERMISSION_DENIED'),
                $code === 100 => new ProviderException('Facebook không tìm thấy bài đăng (có thể đã bị xóa).', 'NOT_FOUND'),
                $response->status() === 429 || in_array($code, [4, 17, 32, 613], true) => new ProviderException('Facebook đang giới hạn số lần gọi, sẽ thử lại sau.', 'RATE_LIMITED'),
                default => new ProviderException('Facebook báo lỗi: '.mb_substr((string) ($error['message'] ?? 'không rõ'), 0, 200), 'FACEBOOK_ERROR'),
            };
        }

        return $response;
    }
}
