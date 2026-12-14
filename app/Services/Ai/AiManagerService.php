<?php

namespace App\Services\Ai;

use App\Support\AiBudget;
use App\Exceptions\BusinessRuleException;
use App\Jobs\RunAiPlanJob;
use App\Models\Agent;
use App\Models\AiPlan;
use App\Models\AiPlanVersion;
use App\Models\AiRun;
use App\Models\Approval;
use App\Models\Campaign;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use App\Support\Notifier;

/**
 * AI Manager (PLAN §6): tiếp nhận mục tiêu, tạo kế hoạch đề xuất,
 * chia nhiệm vụ, chọn Agent và gửi duyệt. Không tự thực thi hành động bên ngoài.
 */
class AiManagerService
{
    public function __construct(private ProviderManager $providers) {}

    public function requestPlan(User $user, array $input, ?string $idempotencyKey = null): AiPlan
    {
        if ($idempotencyKey) {
            $existing = AiPlan::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }

        $this->assertWithinLimits($user);
        $agent = $this->managerAgent($user->organization_id);

        $plan = DB::transaction(function () use ($user, $input, $idempotencyKey, $agent) {
            $plan = AiPlan::create([
                'campaign_id' => $input['campaign_id'] ?? null,
                'title' => mb_substr($input['objective'], 0, 200),
                'input' => $input,
                'status' => 'generating',
                'idempotency_key' => $idempotencyKey,
                'requested_by' => $user->id,
            ]);
            $this->createRun($plan, $agent, 'plan_generation', $user);

            return $plan;
        });

        AuditLogger::log('ai_plan.requested', $plan, ['campaign_id' => $plan->campaign_id]);
        $this->dispatchLatestRun($plan);

        return $plan->fresh();
    }

    /** Approval "Request Revision": AI Manager tạo phiên bản mới theo nhận xét. */
    public function requestRevision(AiPlan $plan, User $user, string $feedback): AiRun
    {
        $this->assertWithinLimits($user);
        $agent = $this->managerAgent($plan->organization_id);

        $run = DB::transaction(function () use ($plan, $user, $feedback, $agent) {
            $plan->update(['status' => 'changes_requested']);

            return $this->createRun($plan, $agent, 'plan_revision', $user, $feedback);
        });

        $this->dispatchLatestRun($plan);

        return $run;
    }

    /** Người dùng chỉnh sửa đề xuất trước khi duyệt → phiên bản mới, không ghi đè. */
    public function saveHumanVersion(AiPlan $plan, User $user, array $content, ?string $note = null): AiPlanVersion
    {
        if (! $plan->isEditable()) {
            throw new BusinessRuleException('Chỉ chỉnh sửa được đề xuất đang chờ duyệt.', 'PLAN_NOT_EDITABLE');
        }

        $allowed = Agent::where('organization_id', $plan->organization_id)->where('enabled', true)->pluck('code')->all();
        $normalized = PlanNormalizer::normalize($content, $allowed);

        return DB::transaction(function () use ($plan, $user, $normalized, $note) {
            $version = $this->addVersion($plan, $normalized, 'human', null, $user, $note);
            $approval = $plan->latestApproval();
            if ($approval && $approval->status === 'pending') {
                $approval->update(['subject_version' => $version->version]);
                $approval->events()->create([
                    'actor_id' => $user->id, 'action' => 'edited',
                    'subject_version' => $version->version, 'comment' => $note,
                ]);
            }
            AuditLogger::log('ai_plan.edited', $plan, ['version' => $version->version]);

            return $version;
        });
    }

    public function cancelRun(AiRun $run): AiRun
    {
        if ($run->isFinished()) {
            throw new BusinessRuleException('AI Run đã kết thúc, không thể hủy.', 'RUN_FINISHED');
        }

        DB::transaction(function () use ($run) {
            $run->update(['status' => 'cancelled', 'finished_at' => now()]);
            if ($plan = $run->plan) {
                $this->restorePlanAfterFailedRun($plan, 'AI Run đã bị hủy.');
            }
            if ($task = $run->task) {
                $task->update(['execution_status' => 'failed']);
            }
            if ($project = $run->videoProject) {
                $project->update([
                    'status' => $project->script ? 'script_ready' : 'failed',
                    'last_error' => 'Lần viết kịch bản đã bị hủy.',
                ]);
            }
            if ($post = $run->socialPost) {
                $post->update(['ai_status' => 'failed', 'last_error' => 'Lần AI viết caption đã bị hủy.']);
            }
        });
        AuditLogger::log('ai_run.cancelled', $run);

        return $run->fresh();
    }

    /**
     * Thực thi một AI Run (được gọi từ queue job).
     */
    public function execute(AiRun $run): void
    {
        $run = AiRun::withoutGlobalScopes()->find($run->id);
        if (! $run || $run->status !== 'queued') {
            return; // đã hủy hoặc đã xử lý: không chạy lại
        }

        $plan = AiPlan::withoutGlobalScopes()->findOrFail($run->ai_plan_id);
        $agent = Agent::withoutGlobalScopes()->with('provider')->find($run->agent_id);

        $run->update(['status' => 'running', 'started_at' => now()]);

        $response = null;
        try {
            if (! $agent || ! $agent->isUsable()) {
                throw new ProviderException('Agent AI Manager hoặc Provider của nó đã bị tắt.', 'AGENT_UNAVAILABLE');
            }

            $allowedAgents = Agent::withoutGlobalScopes()
                ->where('organization_id', $plan->organization_id)
                ->where('enabled', true)->where('code', '!=', $agent->code)
                ->get(['code', 'name', 'role', 'description', 'capabilities']);

            $request = new GenerateRequest(
                model: $run->model,
                system: PromptBuilder::system($agent),
                prompt: PromptBuilder::planPrompt($plan, $allowedAgents, $run->input_summary['feedback'] ?? null),
                maxTokens: config('ai.max_output_tokens'),
            );

            $response = $this->providers->generate($run, $agent->provider, $request);
            $content = PlanNormalizer::fromText($response->text, $allowedAgents->pluck('code')->all());
        } catch (ProviderException $e) {
            $this->failRun($run, $plan, $e, $response);

            return;
        } catch (\Throwable $e) {
            report($e); // chi tiết chỉ vào log máy chủ; người dùng thấy thông điệp an toàn
            $this->failRun($run, $plan, new ProviderException('Lỗi hệ thống khi xử lý AI Run.', 'INTERNAL_ERROR'), $response);

            return;
        }

        DB::transaction(function () use ($run, $plan, $response, $content) {
            $run->refresh();
            if ($run->status === 'cancelled') {
                $run->update(ProviderManager::usageFields($run, $response)); // bỏ kết quả nhưng vẫn ghi token đã tốn

                return;
            }

            $run->update([
                'status' => 'succeeded',
                'finished_at' => now(),
                'output' => $response->text,
                'input_tokens' => $response->inputTokens,
                'output_tokens' => $response->outputTokens,
                'estimated_cost' => ProviderManager::estimateCost($run->model, $response->inputTokens, $response->outputTokens),
            ]);

            $version = $this->addVersion($plan, $content, 'ai', $run, null);
            $plan->update(['status' => 'pending_approval']);
            $this->submitForApproval($plan, $version->version);
        });
    }

    /** Lần lập kế hoạch bị gián đoạn (worker dừng giữa chừng). */
    public function abandonRun(AiRun $run, string $message): void
    {
        if ($plan = AiPlan::withoutGlobalScopes()->find($run->ai_plan_id)) {
            $this->failRun($run, $plan, new ProviderException($message, 'INTERRUPTED'));
        }
    }

    private function failRun(AiRun $run, AiPlan $plan, ProviderException $e, ?GenerateResponse $response = null): void
    {
        DB::transaction(function () use ($run, $plan, $e, $response) {
            $run->update([
                'status' => $e->errorCode === 'CONNECTION_ERROR' ? 'timeout' : 'failed',
                'finished_at' => now(),
                'error_code' => $e->errorCode,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ] + ProviderManager::usageFields($run, $response));
            $this->restorePlanAfterFailedRun($plan, 'AI chỉnh sửa thất bại: '.$e->getMessage());
        });
    }

    /** Lần tạo đầu lỗi → plan failed; lần chỉnh sửa lỗi → giữ phiên bản cũ, trả về chờ duyệt. */
    private function restorePlanAfterFailedRun(AiPlan $plan, string $reason): void
    {
        if ($plan->current_version === 0) {
            $plan->update(['status' => 'failed']);

            return;
        }

        $plan->update(['status' => 'pending_approval']);
        $approval = $plan->approvals()->latest('id')->first();
        if ($approval && $approval->status === 'changes_requested') {
            $approval->update(['status' => 'pending']);
            $approval->events()->create([
                'action' => 'resubmitted', 'subject_version' => $plan->current_version, 'comment' => $reason,
            ]);
        }
    }

    private function submitForApproval(AiPlan $plan, int $version): void
    {
        $approval = $plan->approvals()->latest('id')->first();

        if ($approval && $approval->status === 'changes_requested') {
            $approval->update(['status' => 'pending', 'subject_version' => $version]);
            $approval->events()->create(['action' => 'resubmitted', 'subject_version' => $version]);
            Notifier::approvalRequested($approval);

            return;
        }

        $approval = Approval::withoutGlobalScopes()->create([
            'organization_id' => $plan->organization_id,
            'subject_type' => $plan->getMorphClass(),
            'subject_id' => $plan->id,
            'subject_version' => $version,
            'status' => 'pending',
            'requested_by' => $plan->requested_by,
        ]);
        $approval->events()->create(['actor_id' => $plan->requested_by, 'action' => 'submitted', 'subject_version' => $version]);
        Notifier::approvalRequested($approval);
    }

    private function addVersion(AiPlan $plan, array $content, string $source, ?AiRun $run, ?User $user, ?string $note = null): AiPlanVersion
    {
        $number = $plan->current_version + 1;
        $version = $plan->versions()->create([
            'version' => $number,
            'content' => $content,
            'source' => $source,
            'ai_run_id' => $run?->id,
            'note' => $note,
            'created_by' => $user?->id,
        ]);
        $plan->update(['current_version' => $number]);

        return $version;
    }

    private function createRun(AiPlan $plan, Agent $agent, string $type, User $user, ?string $feedback = null): AiRun
    {
        return AiRun::create([
            'organization_id' => $plan->organization_id,
            'type' => $type,
            'campaign_id' => $plan->campaign_id,
            'ai_plan_id' => $plan->id,
            'agent_id' => $agent->id,
            'agent_version' => $agent->version,
            'provider_id' => $agent->provider_id,
            'model' => $agent->effectiveModel(),
            'input_summary' => array_filter([
                'objective' => mb_substr($plan->input['objective'] ?? '', 0, 500),
                'campaign_id' => $plan->campaign_id,
                'feedback' => $feedback,
                'base_version' => $plan->current_version ?: null,
            ], fn ($v) => $v !== null),
            'status' => 'queued',
            'requested_by' => $user->id,
        ]);
    }

    private function dispatchLatestRun(AiPlan $plan): void
    {
        $run = AiRun::withoutGlobalScopes()->where('ai_plan_id', $plan->id)->latest('id')->first();
        RunAiPlanJob::dispatch($run->id)->afterCommit();
    }

    private function managerAgent(int $organizationId): Agent
    {
        $agent = Agent::withoutGlobalScopes()->with('provider')
            ->where('organization_id', $organizationId)
            ->where('code', config('ai.manager_agent_code'))->first();

        if (! $agent || ! $agent->isUsable()) {
            throw new BusinessRuleException(
                'AI Manager chưa sẵn sàng: cần bật Agent "'.config('ai.manager_agent_code').'" và Provider của nó.',
                'AI_MANAGER_UNAVAILABLE',
            );
        }

        return $agent;
    }

    /** Kiểm soát chi phí: giới hạn số lần chạy/ngày/người và ngân sách tháng của tổ chức. */
    public function assertWithinLimits(User $user): void
    {
        $runsToday = AiRun::withoutGlobalScopes()->where('requested_by', $user->id)
            ->where('created_at', '>=', now()->startOfDay())->count();
        if ($runsToday >= config('ai.max_runs_per_user_per_day')) {
            throw new BusinessRuleException('Bạn đã đạt giới hạn số lần chạy AI trong ngày.', 'AI_RUN_LIMIT', 429);
        }

        // Ngân sách tháng tính chung chi phí viết chữ + làm video
        AiBudget::assertCanSpend($user->organization_id);
    }

    public static function campaignFor(AiPlan $plan): ?Campaign
    {
        return $plan->campaign_id ? Campaign::withoutGlobalScopes()->find($plan->campaign_id) : null;
    }
}
