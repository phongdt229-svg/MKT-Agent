<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlanRequest;
use App\Models\Agent;
use App\Models\AiPlan;
use App\Models\AiRun;
use App\Models\Campaign;
use App\Models\Task;
use App\Services\Ai\AiManagerService;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AiPlanController extends Controller
{
    public function __construct(private AiManagerService $manager, private ApprovalService $approvals) {}

    public function index(Request $request)
    {
        $this->authorizeView($request);

        return view('ai.index', [
            'campaigns' => Campaign::whereNotIn('status', ['archived', 'completed'])->orderBy('name')->get(['id', 'name']),
            'plans' => AiPlan::with('campaign:id,name', 'requester:id,name')->latest('id')->paginate(15),
            'selectedCampaign' => $request->query('campaign_id'),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(PlanRequest $request)
    {
        $key = $request->input('idempotency_key');
        $plan = $this->manager->requestPlan($request->user(), $request->planInput(), is_string($key) ? mb_substr($key, 0, 100) : null);

        return redirect()->route('ai.plans.show', $plan)->with('success', 'Đã gửi yêu cầu cho AI Manager.');
    }

    public function show(Request $request, AiPlan $plan)
    {
        $this->authorizeView($request);
        $plan->load('campaign:id,name', 'requester:id,name', 'versions.creator:id,name', 'runs', 'tasks:id,ai_plan_id,title,status,assignee_type,execution_status');
        $versionNo = (int) $request->query('version', $plan->current_version);

        return view('ai.plan', [
            'plan' => $plan,
            'version' => $plan->versions->firstWhere('version', $versionNo) ?? $plan->versions->first(),
            'approval' => $plan->latestApproval()?->load('events.actor:id,name'),
            'agents' => Agent::pluck('name', 'code'),
        ]);
    }

    public function edit(Request $request, AiPlan $plan)
    {
        abort_unless($request->user()->hasPermission('ai.plan'), 403);
        abort_unless($plan->isEditable(), 409, 'Đề xuất không ở trạng thái chờ duyệt.');

        return view('ai.edit', [
            'plan' => $plan,
            'content' => $plan->versions()->first()->content,
            'agents' => Agent::where('enabled', true)->orderBy('name')->pluck('name', 'code'),
        ]);
    }

    public function update(Request $request, AiPlan $plan)
    {
        abort_unless($request->user()->hasPermission('ai.plan'), 403);
        $data = $request->validate([
            'summary' => 'nullable|string|max:5000',
            'tasks' => 'required|array|min:1|max:30',
            'tasks.*.title' => 'nullable|string|max:255',
            'tasks.*.description' => 'nullable|string|max:5000',
            'tasks.*.agent_code' => 'nullable|string|max:60',
            'tasks.*.priority' => ['nullable', Rule::in(array_keys(Task::PRIORITIES))],
            'tasks.*.due_in_days' => 'nullable|integer|min:0|max:365',
            'tasks.*.estimated_minutes' => 'nullable|integer|min:0|max:100000',
            'tasks.*.remove' => 'nullable',
            'note' => 'nullable|string|max:1000',
        ]);

        $content = $plan->versions()->first()->content;
        $content['summary'] = $data['summary'] ?? $content['summary'];
        $content['tasks'] = collect($data['tasks'])
            ->reject(fn ($t) => ! empty($t['remove']) || trim((string) ($t['title'] ?? '')) === '')
            ->map(fn ($t) => \Illuminate\Support\Arr::except($t, 'remove'))->values()->all();

        $this->manager->saveHumanVersion($plan, $request->user(), $content, $data['note'] ?? 'Chỉnh sửa thủ công');

        return redirect()->route('ai.plans.show', $plan)->with('success', 'Đã lưu phiên bản mới của đề xuất.');
    }

    public function decide(Request $request, AiPlan $plan)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(ApprovalService::ACTIONS)],
            'comment' => 'nullable|string|max:5000',
        ]);
        $approval = $plan->latestApproval();
        abort_unless($approval, 404);

        $user = $request->user();
        if ($data['action'] === 'comment') {
            abort_unless($user->hasPermission('approvals.decide') || (int) $approval->requested_by === $user->id, 403);
        }
        $this->approvals->decide($approval, $user, $data['action'], $data['comment'] ?? null);

        $messages = [
            'approve' => 'Đã phê duyệt. Nhiệm vụ chính thức đã được tạo.',
            'reject' => 'Đã từ chối đề xuất.',
            'request_changes' => 'Đã yêu cầu AI Manager chỉnh sửa.',
            'comment' => 'Đã gửi nhận xét.',
        ];

        return redirect()->route('ai.plans.show', $plan)->with('success', $messages[$data['action']]);
    }

    public function cancelRun(Request $request, AiRun $run)
    {
        abort_unless((int) $run->requested_by === $request->user()->id || $request->user()->hasPermission('approvals.decide'), 403);
        $this->manager->cancelRun($run);

        return back()->with('success', 'Đã hủy AI Run.');
    }

    private function authorizeView(Request $request): void
    {
        $u = $request->user();
        abort_unless($u->hasPermission('ai.plan') || $u->hasPermission('approvals.decide') || $u->hasPermission('audit.view'), 403);
    }
}
