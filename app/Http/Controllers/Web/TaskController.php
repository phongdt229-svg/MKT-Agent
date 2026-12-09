<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\TaskRequest;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskService;
use App\Support\TaskFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function __construct(private TaskService $tasks) {}

    public function index(Request $request)
    {
        $query = TaskFilters::apply(Task::visibleTo($request->user()), $request->query())
            ->with('campaign:id,name', 'assigneeUser:id,name', 'assigneeAgent:id,name');

        return view('tasks.index', $this->lookups($request) + [
            'tasks' => $query->paginate(20)->withQueryString(),
        ]);
    }

    public function board(Request $request)
    {
        $tasks = TaskFilters::apply(Task::visibleTo($request->user()), $request->except('status'))
            ->with('campaign:id,name', 'assigneeUser:id,name', 'assigneeAgent:id,name')
            ->limit(500)->get()->groupBy('status');

        return view('tasks.board', $this->lookups($request) + ['grouped' => $tasks]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Task::class);

        return view('tasks.form', $this->lookups($request) + [
            'task' => new Task(['priority' => 'normal', 'status' => 'todo', 'campaign_id' => $request->query('campaign_id')]),
        ]);
    }

    public function store(TaskRequest $request)
    {
        Gate::authorize('create', Task::class);
        $task = $this->tasks->create($request->user(), $request->validated());

        return redirect()->route('tasks.show', $task)->with('success', 'Đã tạo nhiệm vụ.');
    }

    public function show(Request $request, Task $task)
    {
        Gate::authorize('view', $task);
        $task->load('campaign:id,name', 'plan:id,title', 'parent:id,title', 'histories.user:id,name', 'comments.user:id,name', 'creator:id,name',
            'assigneeAgent', 'deliverables.creator:id,name', 'runs');
        $version = (int) $request->query('v', $task->deliverable_version);
        $deliverable = $task->deliverables->firstWhere('version', $version) ?? $task->deliverables->first();

        return view('tasks.show', $this->lookups($request) + ['task' => $task, 'deliverable' => $deliverable]);
    }

    public function edit(Request $request, Task $task)
    {
        Gate::authorize('update', $task);

        return view('tasks.form', $this->lookups($request) + ['task' => $task]);
    }

    public function update(TaskRequest $request, Task $task)
    {
        Gate::authorize('update', $task);
        $this->tasks->update($task, $request->user(), $request->validated());

        return redirect()->route('tasks.show', $task)->with('success', 'Đã cập nhật nhiệm vụ.');
    }

    public function assign(Request $request, Task $task)
    {
        Gate::authorize('assign', $task);
        $request->validate(['assignee' => 'nullable|string|max:30']);
        [$type, $id] = array_pad(explode(':', (string) $request->input('assignee'), 2), 2, null);
        $this->tasks->assign($task, $request->user(), in_array($type, ['user', 'agent'], true) ? $type : null, $id ? (int) $id : null);

        return back()->with('success', 'Đã cập nhật người phụ trách.');
    }

    public function transition(Request $request, Task $task)
    {
        Gate::authorize('transition', $task);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Task::STATUSES))],
            'reason' => 'nullable|string|max:500',
        ]);
        $this->tasks->transition($task, $request->user(), $data['status'], $data['reason'] ?? null);

        return back()->with('success', 'Đã chuyển trạng thái: '.Task::STATUSES[$data['status']]);
    }

    public function comment(Request $request, Task $task)
    {
        Gate::authorize('comment', $task);
        $data = $request->validate(['body' => 'required|string|max:5000']);
        $this->tasks->comment($task, $request->user(), $data['body']);

        return back()->with('success', 'Đã gửi bình luận.');
    }

    private function lookups(Request $request): array
    {
        return [
            'campaigns' => Campaign::where('status', '!=', 'archived')->orderBy('name')->get(['id', 'name']),
            'users' => User::inOrganization($request->user()->organization_id)->get(['id', 'name']),
            'agents' => Agent::with('provider')->orderBy('name')->get()->filter->isUsable()->values(),
        ];
    }
}
