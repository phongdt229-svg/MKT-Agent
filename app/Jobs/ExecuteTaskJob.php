<?php

namespace App\Jobs;

use App\Models\AiRun;
use App\Services\Ai\AgentExecutionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Giai đoạn 6: Agent thực hiện một nhiệm vụ và nộp bản nháp kết quả. */
class ExecuteTaskJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $runId) {}

    public function handle(AgentExecutionService $service): void
    {
        if ($run = AiRun::withoutGlobalScopes()->find($this->runId)) {
            $service->execute($run);
        }
    }
}
