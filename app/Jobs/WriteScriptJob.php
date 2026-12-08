<?php

namespace App\Jobs;

use App\Models\AiRun;
use App\Services\Studio\StudioService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Khâu 1: Biên kịch AI viết kịch bản + caption. */
class WriteScriptJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $runId) {}

    public function handle(StudioService $studio): void
    {
        if ($run = AiRun::withoutGlobalScopes()->find($this->runId)) {
            $studio->executeScript($run);
        }
    }
}
