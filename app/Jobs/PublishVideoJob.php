<?php

namespace App\Jobs;

use App\Services\Studio\StudioService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Khâu 4: đăng video đã duyệt lên fanpage. Không retry tự động để tránh đăng trùng. */
class PublishVideoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $projectId) {}

    public function handle(StudioService $studio): void
    {
        $studio->executePublish($this->projectId);
    }
}
