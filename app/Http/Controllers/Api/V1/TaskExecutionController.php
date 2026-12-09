<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskDeliverable;
use App\Services\Ai\AgentExecutionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** API Giai đoạn 6: Agent thực hiện nhiệm vụ. */
class TaskExecutionController extends Controller
{
    public function __construct(private AgentExecutionService $execution) {}

    public function execute(Request $request, Task $task)
    {
        Gate::authorize('execute', $task);
        $data = $request->validate(['feedback' => 'nullable|string|max:3000']);
        $run = $this->execution->start($task, $request->user(), $data['feedback'] ?? null);

        return ApiResponse::ok([
            'task_id' => $task->id,
            'run_id' => $run->uuid,
            'status_url' => url("/api/v1/ai/runs/{$run->uuid}"),
        ], 202);
    }

    public function deliverables(Request $request, Task $task)
    {
        Gate::authorize('view', $task);

        return ApiResponse::ok([
            'task_id' => $task->id,
            'execution_status' => $task->execution_status,
            'versions' => $task->deliverables()->get()->map(fn (TaskDeliverable $d) => [
                'version' => $d->version,
                'source' => $d->source,
                'summary' => $d->summary,
                'content' => $d->content,
                'meta' => $d->meta,
                'note' => $d->note,
                'created_at' => $d->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function accept(Request $request, Task $task)
    {
        Gate::authorize('review', $task);
        $data = $request->validate(['comment' => 'nullable|string|max:2000']);
        $task = $this->execution->accept($task, $request->user(), $data['comment'] ?? null);

        return ApiResponse::ok(['task_id' => $task->id, 'status' => $task->status, 'execution_status' => $task->execution_status]);
    }
}
