<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AiPlan;
use App\Models\Task;
use App\Services\Ai\AgentExecutionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Giai đoạn 6: giao Agent thực hiện nhiệm vụ và nghiệm thu kết quả. */
class TaskExecutionController extends Controller
{
    public function __construct(private AgentExecutionService $execution) {}

    public function execute(Request $request, Task $task)
    {
        Gate::authorize('execute', $task);
        $data = $request->validate(['feedback' => 'nullable|string|max:3000']);
        $feedback = isset($data['feedback']) && trim($data['feedback']) !== '' ? trim($data['feedback']) : null;
        $this->execution->start($task, $request->user(), $feedback);

        return redirect()->route('tasks.show', $task)->with('success', $feedback
            ? 'Đã yêu cầu Agent làm lại theo nhận xét.'
            : 'Đã giao Agent thực hiện. Kết quả sẽ hiện ở đây khi xong.');
    }

    /** Giao các Agent thực hiện mọi nhiệm vụ (đã gán Agent, chưa chạy) của một kế hoạch đã duyệt. */
    public function executePlan(Request $request, AiPlan $plan)
    {
        abort_unless($request->user()->hasPermission('tasks.manage'), 403);
        $tasks = Task::where('ai_plan_id', $plan->id)->where('assignee_type', 'agent')
            ->whereIn('status', ['todo', 'in_progress'])->whereNull('execution_status')->get();

        $started = 0;
        $errors = [];
        foreach ($tasks as $task) {
            try {
                $this->execution->start($task, $request->user());
                $started++;
            } catch (BusinessRuleException $e) {
                $errors[] = "{$task->title}: {$e->getMessage()}";
            }
        }

        $back = redirect()->route('ai.plans.show', $plan);
        if ($started === 0 && $errors === []) {
            return $back->with('error', 'Không có nhiệm vụ nào cần giao cho Agent.');
        }

        return $back->with($errors ? 'error' : 'success', trim(
            ($started ? "Đã giao {$started} nhiệm vụ cho các Agent thực hiện. " : '').
            ($errors ? 'Không giao được: '.implode('; ', array_slice($errors, 0, 3)) : '')
        ));
    }

    public function edit(Request $request, Task $task)
    {
        Gate::authorize('review', $task);
        $latest = $task->latestDeliverable();
        abort_unless($latest, 404);

        return view('tasks.deliverable', ['task' => $task, 'deliverable' => $latest]);
    }

    public function update(Request $request, Task $task)
    {
        Gate::authorize('review', $task);
        $data = $request->validate([
            'summary' => 'required|string|max:1000',
            'content' => 'required|string|max:60000',
            'note' => 'nullable|string|max:1000',
        ], [], ['summary' => 'tóm tắt', 'content' => 'nội dung kết quả']);
        $version = $this->execution->saveHumanVersion($task, $request->user(), $data['summary'], $data['content'], $data['note'] ?? 'Chỉnh sửa thủ công');

        return redirect()->route('tasks.show', $task)->with('success', "Đã lưu kết quả phiên bản v{$version->version}.");
    }

    public function accept(Request $request, Task $task)
    {
        Gate::authorize('review', $task);
        $data = $request->validate(['comment' => 'nullable|string|max:2000']);
        $this->execution->accept($task, $request->user(), $data['comment'] ?? null);

        return redirect()->route('tasks.show', $task)->with('success', 'Đã nghiệm thu kết quả. Nhiệm vụ đã hoàn thành.');
    }
}
