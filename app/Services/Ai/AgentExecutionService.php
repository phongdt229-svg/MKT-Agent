<?php

namespace App\Services\Ai;

use App\Exceptions\BusinessRuleException;
use App\Jobs\ExecuteTaskJob;
use App\Models\Agent;
use App\Models\AiRun;
use App\Models\Task;
use App\Models\TaskDeliverable;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\TaskService;
use Illuminate\Support\Facades\DB;
use App\Support\Notifier;

/**
 * Giai đoạn 6 — Agent Execution.
 * Agent được giao nhiệm vụ → tạo bản nháp kết quả (có phiên bản) → nhiệm vụ "Chờ kiểm tra"
 * → con người nghiệm thu (Hoàn thành) / yêu cầu làm lại / sửa tay.
 * Agent không bao giờ thực hiện hành động bên ngoài (đăng bài, gửi email, chi tiền).
 */
class AgentExecutionService
{
    /** Trạng thái nhiệm vụ cho phép giao Agent chạy. */
    public const RUNNABLE = ['todo', 'in_progress', 'review'];

    public function __construct(
        private ProviderManager $providers,
        private AiManagerService $aiManager,
        private TaskService $tasks,
    ) {}

    public function canRun(Task $task): bool
    {
        return $task->assignee_type === 'agent'
            && in_array($task->status, self::RUNNABLE, true)
            && $task->execution_status !== 'running';
    }

    /** Giao Agent thực hiện (hoặc làm lại theo nhận xét). */
    public function start(Task $task, User $user, ?string $feedback = null): AiRun
    {
        if ($task->assignee_type !== 'agent') {
            throw new BusinessRuleException('Nhiệm vụ chưa được giao cho Agent.', 'TASK_NOT_ASSIGNED_TO_AGENT');
        }
        if ($task->execution_status === 'running') {
            throw new BusinessRuleException('Agent đang thực hiện nhiệm vụ này.', 'TASK_RUNNING', 409);
        }
        if (! in_array($task->status, self::RUNNABLE, true)) {
            throw new BusinessRuleException('Chỉ giao Agent thực hiện nhiệm vụ ở trạng thái Cần làm / Đang thực hiện / Chờ kiểm tra.', 'TASK_NOT_RUNNABLE', 409);
        }
        if ($feedback !== null && trim($feedback) === '') {
            throw new BusinessRuleException('Vui lòng nhập nội dung cần Agent làm lại.', 'COMMENT_REQUIRED');
        }
        $agent = Agent::with('provider')->find($task->assignee_id);
        if (! $agent || ! $agent->isUsable()) {
            throw new BusinessRuleException('Agent được giao đang tắt hoặc Provider của nó chưa hoạt động.', 'AGENT_UNAVAILABLE');
        }
        $this->aiManager->assertWithinLimits($user);

        $run = DB::transaction(function () use ($task, $user, $feedback, $agent) {
            $task = Task::lockForUpdate()->findOrFail($task->id);
            if ($task->execution_status === 'running') {
                throw new BusinessRuleException('Agent đang thực hiện nhiệm vụ này.', 'TASK_RUNNING', 409);
            }
            if ($task->status !== 'in_progress') {
                $this->setStatus($task, $user, 'in_progress');
            }
            $task->update(['execution_status' => 'running']);

            $run = AiRun::create([
                'organization_id' => $task->organization_id,
                'type' => $feedback !== null ? 'task_revision' : 'task_execution',
                'campaign_id' => $task->campaign_id,
                'task_id' => $task->id,
                'agent_id' => $agent->id,
                'agent_version' => $agent->version,
                'provider_id' => $agent->provider_id,
                'model' => $agent->effectiveModel(),
                'input_summary' => array_filter([
                    'task' => $task->title,
                    'feedback' => $feedback,
                    'base_version' => $task->deliverable_version ?: null,
                ], fn ($v) => $v !== null),
                'status' => 'queued',
                'requested_by' => $user->id,
            ]);
            if ($feedback !== null) {
                $task->comments()->create(['user_id' => $user->id, 'body' => "↺ Yêu cầu {$agent->name} làm lại: {$feedback}"]);
            }

            return $run;
        });

        AuditLogger::log('task.agent_execution_requested', $task, ['run_id' => $run->id, 'agent' => $agent->code, 'revision' => $feedback !== null]);
        ExecuteTaskJob::dispatch($run->id)->afterCommit();

        return $run;
    }

    /** Gọi từ ExecuteTaskJob. */
    public function execute(AiRun $run): void
    {
        $run = AiRun::withoutGlobalScopes()->find($run->id);
        if (! $run || $run->status !== 'queued') {
            return;
        }
        $task = Task::withoutGlobalScopes()->findOrFail($run->task_id);
        $agent = Agent::withoutGlobalScopes()->with('provider')->find($run->agent_id);
        $previous = TaskDeliverable::where('task_id', $task->id)->orderByDesc('version')->first();
        $run->update(['status' => 'running', 'started_at' => now()]);
        $response = null;

        try {
            if (! $agent || ! $agent->isUsable()) {
                throw new ProviderException('Agent hoặc Provider của nó đã bị tắt.', 'AGENT_UNAVAILABLE');
            }
            $request = new GenerateRequest(
                model: $run->model,
                system: TaskPrompt::system($agent),
                prompt: TaskPrompt::prompt($task, $agent, $run->input_summary['feedback'] ?? null, $previous),
                maxTokens: config('ai.max_output_tokens'),
                task: 'task_execution',
            );
            $response = $this->providers->generate($run, $agent->provider, $request);
            $result = DeliverableNormalizer::fromText($response->text);
        } catch (\Throwable $e) {
            if (! $e instanceof ProviderException) {
                report($e);
                $e = new ProviderException('Lỗi hệ thống khi Agent thực hiện nhiệm vụ.', 'INTERNAL_ERROR');
            }
            $this->failRun($run, $task, $e, $response);

            return;
        }

        DB::transaction(function () use ($run, $task, $response, $result, $agent) {
            $run->refresh();
            if ($run->status === 'cancelled') {
                $run->update(ProviderManager::usageFields($run, $response));

                return;
            }
            $run->update([
                'status' => 'succeeded', 'finished_at' => now(), 'output' => $response->text,
                'input_tokens' => $response->inputTokens, 'output_tokens' => $response->outputTokens,
                'estimated_cost' => ProviderManager::estimateCost($run->model, $response->inputTokens, $response->outputTokens),
            ]);
            $deliverable = $this->addVersion($task, $result, 'ai', $run, null);
            $task->refresh();
            if ($task->status === 'in_progress') {
                $this->setStatus($task, null, 'review', "{$agent->name} đã nộp kết quả v{$deliverable->version}");
            }
            $task->update(['execution_status' => 'awaiting_review']);
            Notifier::deliverableReady($task, $agent->name);
        });
    }

    private function failRun(AiRun $run, Task $task, ProviderException $e, ?\App\Services\Ai\GenerateResponse $response = null): void
    {
        DB::transaction(function () use ($run, $task, $e, $response) {
            $run->update([
                'status' => $e->errorCode === 'CONNECTION_ERROR' ? 'timeout' : 'failed',
                'finished_at' => now(), 'error_code' => $e->errorCode,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ] + ProviderManager::usageFields($run, $response));
            $task->update(['execution_status' => 'failed']);
        });
    }

    /** Agent làm nhiệm vụ bị gián đoạn (worker dừng giữa chừng). */
    public function abandonRun(AiRun $run, string $message): void
    {
        if ($task = Task::withoutGlobalScopes()->find($run->task_id)) {
            $this->failRun($run, $task, new ProviderException($message, 'INTERRUPTED'));
        }
    }

    /** Người dùng chỉnh sửa kết quả → phiên bản mới, không ghi đè. */
    public function saveHumanVersion(Task $task, User $user, string $summary, string $content, ?string $note = null): TaskDeliverable
    {
        if ($task->execution_status === 'running') {
            throw new BusinessRuleException('Agent đang thực hiện, vui lòng chờ.', 'TASK_RUNNING', 409);
        }
        if (in_array($task->status, ['done', 'cancelled'], true)) {
            throw new BusinessRuleException('Nhiệm vụ đã kết thúc, không thể sửa kết quả.', 'TASK_CLOSED', 409);
        }
        $previous = $task->latestDeliverable();
        $result = DeliverableNormalizer::normalize([
            'summary' => $summary, 'deliverable' => $content,
        ] + ($previous?->meta ?? []));

        return DB::transaction(function () use ($task, $user, $result, $note) {
            $version = $this->addVersion($task, $result, 'human', null, $user, $note);
            if ($task->status === 'in_progress') {
                $this->setStatus($task, $user, 'review');
            }
            $task->update(['execution_status' => 'awaiting_review']);
            AuditLogger::log('task.deliverable_edited', $task, ['version' => $version->version]);

            return $version;
        });
    }

    /** Nghiệm thu: dùng phiên bản mới nhất làm kết quả bàn giao và chuyển "Hoàn thành". */
    public function accept(Task $task, User $user, ?string $comment = null): Task
    {
        $latest = $task->latestDeliverable();
        if (! $latest || $task->execution_status !== 'awaiting_review') {
            throw new BusinessRuleException('Chưa có kết quả chờ nghiệm thu.', 'NO_DELIVERABLE', 409);
        }

        return DB::transaction(function () use ($task, $user, $comment, $latest) {
            $this->tasks->update($task, $user, ['result_summary' => $latest->summary." (Kết quả v{$latest->version})"]);
            if ($task->status === 'in_progress') {
                $this->tasks->transition($task, $user, 'review');
            }
            $this->tasks->transition($task, $user, 'done');
            $task->update(['execution_status' => 'accepted']);
            if ($comment) {
                $task->comments()->create(['user_id' => $user->id, 'body' => "✓ Nghiệm thu v{$latest->version}: {$comment}"]);
            }
            AuditLogger::log('task.deliverable_accepted', $task, ['version' => $latest->version]);

            return $task->fresh();
        });
    }

    private function addVersion(Task $task, array $result, string $source, ?AiRun $run, ?User $user, ?string $note = null): TaskDeliverable
    {
        $number = (int) TaskDeliverable::where('task_id', $task->id)->max('version') + 1;
        $deliverable = TaskDeliverable::create([
            'task_id' => $task->id, 'version' => $number,
            'summary' => $result['summary'], 'content' => $result['deliverable'],
            'meta' => array_intersect_key($result, array_flip(['checklist', 'assumptions', 'questions'])),
            'source' => $source, 'ai_run_id' => $run?->id, 'note' => $note, 'created_by' => $user?->id,
        ]);
        $task->update(['deliverable_version' => $number]);

        return $deliverable;
    }

    /** Chuyển trạng thái do hệ thống/Agent thực hiện (ghi lịch sử, không cần quyền người dùng). */
    private function setStatus(Task $task, ?User $user, string $status, ?string $note = null): void
    {
        $old = $task->status;
        $task->update(['status' => $status, 'blocked_reason' => null]);
        $task->histories()->create([
            'user_id' => $user?->id, 'field' => 'status', 'old_value' => $old,
            'new_value' => $status.($note ? " ({$note})" : ''),
        ]);
    }
}
