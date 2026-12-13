<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Agent;
use App\Models\AiPlan;
use App\Models\Approval;
use App\Models\SocialPost;
use App\Models\Task;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Ai\AiManagerService;
use App\Services\Studio\PostService;
use App\Services\Studio\StudioService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use App\Support\Notifier;

/**
 * Approval Workflow (PLAN §6.5). Mọi quyết định đều ghi approval_events và Audit Log.
 */
class ApprovalService
{
    public const ACTIONS = ['approve', 'reject', 'request_changes', 'comment'];

    public function __construct(private AiManagerService $aiManager, private StudioService $studio, private PostService $posts) {}

    public function decide(Approval $approval, User $user, string $action, ?string $comment = null): Approval
    {
        $comment = $comment !== null ? trim($comment) : null;

        if ($action === 'comment') {
            if ($comment === '' || $comment === null) {
                throw new BusinessRuleException('Nhận xét không được để trống.', 'COMMENT_REQUIRED');
            }
            $approval->events()->create([
                'actor_id' => $user->id, 'action' => 'commented',
                'subject_version' => $approval->subject_version, 'comment' => $comment,
            ]);
            AuditLogger::log('approval.commented', $approval);

            return $approval->fresh();
        }

        $this->assertCanDecide($approval, $user);

        if (in_array($action, ['reject', 'request_changes'], true) && ($comment === null || $comment === '')) {
            throw new BusinessRuleException('Vui lòng nhập lý do / nội dung cần chỉnh sửa.', 'COMMENT_REQUIRED');
        }

        if ($approval->subject instanceof VideoProject) {
            $result = match ($action) {
                'approve' => $this->studio->approve($approval, $user, $comment),
                'reject' => $this->studio->reject($approval, $user, $comment),
                'request_changes' => $this->studio->requestChanges($approval, $user, $comment),
                default => throw new BusinessRuleException('Hành động không hợp lệ.', 'INVALID_ACTION'),
            };
        } elseif ($approval->subject instanceof SocialPost) {
            $result = match ($action) {
                'approve' => $this->posts->approve($approval, $user, $comment),
                'reject' => $this->posts->reject($approval, $user, $comment),
                'request_changes' => $this->posts->requestChanges($approval, $user, $comment),
                default => throw new BusinessRuleException('Hành động không hợp lệ.', 'INVALID_ACTION'),
            };
        } else {
            $result = match ($action) {
                'approve' => $this->approve($approval, $user, $comment),
                'reject' => $this->reject($approval, $user, $comment),
                'request_changes' => $this->requestChanges($approval, $user, $comment),
                default => throw new BusinessRuleException('Hành động không hợp lệ.', 'INVALID_ACTION'),
            };
        }
        Notifier::approvalDecided($result, $user, $action, $comment);

        return $result;
    }

    public function assertCanDecide(Approval $approval, User $user): void
    {
        if (! $user->hasPermission('approvals.decide')) {
            throw new AuthorizationException('Bạn không có quyền phê duyệt.');
        }
        if ((int) $approval->requested_by === $user->id) {
            throw new BusinessRuleException('Người tạo đề xuất không được tự phê duyệt đề xuất của mình.', 'SELF_APPROVAL_FORBIDDEN', 403);
        }
        if ($approval->status !== 'pending') {
            throw new BusinessRuleException('Đề xuất không ở trạng thái chờ duyệt.', 'APPROVAL_NOT_PENDING', 409);
        }
    }

    private function approve(Approval $approval, User $user, ?string $comment): Approval
    {
        DB::transaction(function () use ($approval, $user, $comment) {
            /** @var AiPlan $plan */
            $plan = AiPlan::lockForUpdate()->findOrFail($approval->subject_id);
            $approval->refresh();
            if ($approval->status !== 'pending') {
                throw new BusinessRuleException('Đề xuất đã được xử lý.', 'APPROVAL_NOT_PENDING', 409);
            }

            $approval->update(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now()]);
            $approval->events()->create([
                'actor_id' => $user->id, 'action' => 'approved',
                'subject_version' => $approval->subject_version, 'comment' => $comment,
            ]);
            $plan->update(['status' => 'approved']);
            $count = $this->createTasksFromPlan($plan, $approval->subject_version);

            AuditLogger::log('approval.approved', $approval, ['plan_id' => $plan->id, 'version' => $approval->subject_version, 'tasks_created' => $count]);
        });

        return $approval->fresh();
    }

    private function reject(Approval $approval, User $user, string $comment): Approval
    {
        DB::transaction(function () use ($approval, $user, $comment) {
            $approval->update(['status' => 'rejected', 'decided_by' => $user->id, 'decided_at' => now()]);
            $approval->events()->create([
                'actor_id' => $user->id, 'action' => 'rejected',
                'subject_version' => $approval->subject_version, 'comment' => $comment,
            ]);
            $approval->subject->update(['status' => 'rejected']);
            AuditLogger::log('approval.rejected', $approval, ['reason' => $comment]);
        });

        return $approval->fresh();
    }

    private function requestChanges(Approval $approval, User $user, string $comment): Approval
    {
        DB::transaction(function () use ($approval, $user, $comment) {
            $approval->update(['status' => 'changes_requested']);
            $approval->events()->create([
                'actor_id' => $user->id, 'action' => 'changes_requested',
                'subject_version' => $approval->subject_version, 'comment' => $comment,
            ]);
            AuditLogger::log('approval.changes_requested', $approval);
        });

        $this->aiManager->requestRevision($approval->subject, $user, $comment);

        return $approval->fresh();
    }

    /**
     * Tạo nhiệm vụ chính thức từ phiên bản đã duyệt. Idempotent: chỉ chạy một lần / plan.
     */
    private function createTasksFromPlan(AiPlan $plan, int $version): int
    {
        if ($plan->tasks_created_at) {
            return 0;
        }

        $content = $plan->versions()->where('version', $version)->firstOrFail()->content;
        $agents = Agent::with('provider')->where('organization_id', $plan->organization_id)->get()->keyBy('code');

        $count = 0;
        foreach ($content['tasks'] ?? [] as $item) {
            $agent = $item['agent_code'] ? $agents->get($item['agent_code']) : null;
            $usable = $agent && $agent->isUsable(); // không giao cho Agent chưa bật/thiếu cấu hình

            Task::create([
                'organization_id' => $plan->organization_id,
                'campaign_id' => $plan->campaign_id,
                'ai_plan_id' => $plan->id,
                'title' => $item['title'],
                'description' => $item['description'] ?? null,
                'assignee_type' => $usable ? 'agent' : null,
                'assignee_id' => $usable ? $agent->id : null,
                'priority' => $item['priority'] ?? 'normal',
                'status' => 'todo',
                'due_at' => isset($item['due_in_days']) ? now()->addDays($item['due_in_days'])->endOfDay() : null,
                'estimated_minutes' => $item['estimated_minutes'] ?? null,
                'source' => 'ai_plan',
                'created_by' => $plan->requested_by,
            ]);
            $count++;
        }

        $plan->update(['tasks_created_at' => now()]);

        return $count;
    }
}
