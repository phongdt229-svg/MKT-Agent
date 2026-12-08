<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\TaskRequest;
use App\Models\Campaign;
use App\Models\Task;
use App\Services\TaskService;
use App\Support\TaskFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function __construct(private TaskService $tasks) {}

    public function index(Request $request, ?Campaign $campaign = null)
    {
        $query = TaskFilters::apply(Task::query()->visibleTo($request->user()), $request->query());
        if ($campaign) {
            $query->where('campaign_id', $campaign->id);
        }

        $page = $query->with(['assigneeUser:id,name', 'assigneeAgent:id,name'])
            ->paginate(min((int) $request->query('per_page', 20), 100));
        $page->getCollection()->transform(fn (Task $t) => $this->payload($t));

        return ApiResponse::ok($page);
    }

    public function store(TaskRequest $request, ?Campaign $campaign = null)
    {
        Gate::authorize('create', Task::class);
        $data = $request->validated();
        if ($campaign) {
            $data['campaign_id'] = $campaign->id;
        }

        return ApiResponse::ok($this->payload($this->tasks->create($request->user(), $data)), 201);
    }

    public function show(Task $task)
    {
        Gate::authorize('view', $task);
        $task->load(['histories.user:id,name', 'comments.user:id,name', 'campaign:id,name']);

        return ApiResponse::ok($this->payload($task) + [
            'histories' => $task->histories,
            'comments' => $task->comments,
        ]);
    }

    public function update(TaskRequest $request, Task $task)
    {
        Gate::authorize('update', $task);

        return ApiResponse::ok($this->payload($this->tasks->update($task, $request->user(), $request->validated())));
    }

    public function assign(Request $request, Task $task)
    {
        Gate::authorize('assign', $task);
        $data = $request->validate([
            'assignee_type' => ['nullable', Rule::in(['user', 'agent'])],
            'assignee_id' => 'nullable|required_with:assignee_type|integer',
        ]);

        return ApiResponse::ok($this->payload($this->tasks->assign($task, $request->user(), $data['assignee_type'] ?? null, $data['assignee_id'] ?? null)));
    }

    public function transition(Request $request, Task $task)
    {
        Gate::authorize('transition', $task);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Task::STATUSES))],
            'reason' => 'nullable|string|max:500',
        ]);

        return ApiResponse::ok($this->payload($this->tasks->transition($task, $request->user(), $data['status'], $data['reason'] ?? null)));
    }

    public function comment(Request $request, Task $task)
    {
        Gate::authorize('comment', $task);
        $data = $request->validate(['body' => 'required|string|max:5000']);
        $this->tasks->comment($task, $request->user(), $data['body']);

        return ApiResponse::ok($task->comments()->with('user:id,name')->first(), 201);
    }

    private function payload(Task $task): array
    {
        return $task->toArray() + [
            'assignee_name' => $task->assigneeName(),
            'is_overdue' => $task->isOverdue(),
            'allowed_transitions' => Task::TRANSITIONS[$task->status] ?? [],
        ];
    }
}
