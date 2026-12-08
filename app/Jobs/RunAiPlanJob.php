<?php

namespace App\Jobs;

use App\Models\AiRun;
use App\Services\Ai\AiManagerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunAiPlanJob implements ShouldQueue
{
    use Queueable;

    /** Retry đã được xử lý trong adapter; job không chạy lại để tránh tạo trùng. */
    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $runId) {}

    public function handle(AiManagerService $manager): void
    {
        $run = AiRun::withoutGlobalScopes()->find($this->runId);
        if ($run) {
            $manager->execute($run);
        }
    }
}
