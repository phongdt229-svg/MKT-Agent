<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlanRequest;
use App\Models\AiPlan;
use App\Models\AiRun;
use App\Services\Ai\AiManagerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AiController extends Controller
{
    public function __construct(private AiManagerService $manager) {}

    /** POST /ai/plans → 202 Accepted + run_id (xử lý bất đồng bộ). */
    public function storePlan(PlanRequest $request)
    {
        $key = $request->header('Idempotency-Key');
        $plan = $this->manager->requestPlan($request->user(), $request->planInput(), $key ? mb_substr($key, 0, 100) : null);
        $run = $plan->runs()->first();

        return ApiResponse::ok([
            'plan_id' => $plan->id,
            'run_id' => $run?->uuid,
            'status' => $run?->status,
            'plan_status' => $plan->status,
            'status_url' => $run ? url("/api/v1/ai/runs/{$run->uuid}") : null,
        ], 202);
    }

    public function plans(Request $request)
    {
        Gate::authorize('ai.plan');
        $query = AiPlan::query()->with('campaign:id,name', 'requester:id,name')->latest('id');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return ApiResponse::ok($query->paginate(min((int) $request->query('per_page', 20), 100)));
    }

    public function showPlan(AiPlan $plan)
    {
        $this->authorizePlanView($plan);
        $plan->load(['versions.creator:id,name', 'campaign:id,name', 'runs', 'tasks:id,ai_plan_id,title,status']);

        return ApiResponse::ok($plan->toArray() + ['approval' => $plan->latestApproval()?->load('events.actor:id,name')]);
    }

    /** Chỉnh sửa đề xuất trước khi duyệt → tạo phiên bản mới. */
    public function updatePlan(Request $request, AiPlan $plan)
    {
        Gate::authorize('ai.plan');
        $data = $request->validate([
            'content' => 'required|array',
            'content.tasks' => 'required|array|min:1',
            'content.tasks.*.title' => 'required|string|max:255',
            'note' => 'nullable|string|max:1000',
        ]);
        $version = $this->manager->saveHumanVersion($plan, $request->user(), $data['content'], $data['note'] ?? null);

        return ApiResponse::ok($version, 201);
    }

    public function showRun(string $uuid)
    {
        $run = AiRun::where('uuid', $uuid)->with('agent:id,name,code', 'provider:id,name,type')->firstOrFail();
        $this->authorizeRunView($run);

        return ApiResponse::ok($run);
    }

    public function cancelRun(Request $request, string $uuid)
    {
        $run = AiRun::where('uuid', $uuid)->firstOrFail();
        if ((int) $run->requested_by !== $request->user()->id && ! $request->user()->hasPermission('approvals.decide')) {
            abort(403);
        }

        return ApiResponse::ok($this->manager->cancelRun($run));
    }

    private function authorizePlanView(AiPlan $plan): void
    {
        $user = request()->user();
        abort_unless($user->hasPermission('ai.plan') || $user->hasPermission('approvals.decide') || $user->hasPermission('audit.view'), 403);
    }

    private function authorizeRunView(AiRun $run): void
    {
        $user = request()->user();
        abort_unless((int) $run->requested_by === $user->id || $user->hasPermission('approvals.decide')
            || $user->hasPermission('reports.view') || $user->hasPermission('ai.plan'), 403);
    }
}
