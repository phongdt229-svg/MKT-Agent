<?php

namespace App\Services\Marketing;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\VideoProject;

/**
 * Số liệu mô phỏng cho fanpage giả lập: ổn định theo mã bài, tăng dần theo thời gian kể từ lúc đăng
 * (nhanh trong 1–2 ngày đầu rồi chững lại — giống bài thật).
 */
class MockMetricsFetcher implements MetricsFetcher
{
    public function fetch(SocialAccount $account, VideoProject|SocialPost $item): array
    {
        return self::at($item, now());
    }

    public function source(): string
    {
        return 'mock';
    }

    /** Số liệu mô phỏng tại thời điểm $at (dùng cả cho dữ liệu demo theo ngày). */
    public static function at(VideoProject|SocialPost $video, \DateTimeInterface $at): array
    {
        $seed = crc32((string) ($video->post_id ?: $video->id));
        $hours = max(0, ($at->getTimestamp() - ($video->published_at?->getTimestamp() ?? $at->getTimestamp())) / 3600);
        $growth = 1 - exp(-$hours / 30);
        $potential = 1500 + $seed % 12000;

        $isVideo = $video instanceof VideoProject;
        // Bài ảnh / chữ: "lượt xem" = số lần bài hiển thị, thường thấp hơn video và không có thời gian xem
        $views = (int) round($potential * $growth * ($isVideo ? 1 : 0.6));
        $reach = (int) round($views * (1.35 + ($seed % 50) / 100));
        $reactions = (int) round($views * (0.035 + ($seed % 6) / 100));

        return [
            'views' => $views,
            'reach' => $reach,
            'impressions' => (int) round($reach * 1.28),
            'reactions' => $reactions,
            'comments' => (int) round($reactions * (0.12 + ($seed % 7) / 100)),
            'shares' => (int) round($reactions * (0.06 + ($seed % 5) / 100)),
            'clicks' => (int) round($views * (0.012 + ($seed % 4) / 200)),
            'avg_watch_seconds' => $isVideo && $views ? round(14 + ($seed % 45) + ($seed % 10) / 10, 1) : null,
        ];
    }
}
