<?php

namespace App\Jobs;

use App\Services\Studio\PostService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Đăng bài ảnh / chữ đã duyệt lên fanpage. Không retry tự động để tránh đăng trùng. */
class PublishPostJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $postId) {}

    public function handle(PostService $posts): void
    {
        $posts->executePublish($this->postId);
    }
}
