<?php

namespace App\Jobs;

use App\Services\Studio\PostService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** AI viết 3 phiên bản caption cho bài đăng ảnh / chữ. */
class WriteCaptionsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $runId) {}

    public function handle(PostService $posts): void
    {
        $posts->executeCaptions($this->runId);
    }
}
