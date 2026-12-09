<?php

namespace App\Jobs;

use App\Services\Studio\StudioService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Khâu 2: gửi yêu cầu làm phim và kiểm tra tiến độ định kỳ (dịch vụ làm phim chạy bất đồng bộ). */
class RenderVideoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900; // Gemini có thể mất vài phút cho 1 cảnh

    public function __construct(public int $projectId) {}

    public function handle(StudioService $studio): void
    {
        if ($studio->pollRender($this->projectId)) {
            self::dispatch($this->projectId)->delay(now()->addSeconds(config('studio.video.poll_seconds', 5)));
        }
    }
}
