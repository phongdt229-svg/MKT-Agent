<?php

namespace App\Services\Marketing;

use App\Models\SocialAccount;
use App\Models\VideoProject;

interface MetricsFetcher
{
    /**
     * Lấy số liệu hiện tại của bài đăng.
     *
     * @return array{views: int, reach: int, impressions: int, reactions: int, comments: int, shares: int, clicks: ?int, avg_watch_seconds: ?float, warning?: ?string}
     *
     * @throws \App\Services\Ai\ProviderException
     */
    public function fetch(SocialAccount $account, VideoProject $video): array;

    /** Tên nguồn ghi vào post_metrics.source */
    public function source(): string;
}
