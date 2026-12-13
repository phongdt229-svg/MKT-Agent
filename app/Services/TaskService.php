<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Support\Notifier;

/**
 * Task Management (PLAN §4): tạo, cập nhật, phân công, chuyển trạng thái, lịch sử.
 */
class TaskService
{
    /** Trường quan trọng cần lưu lịch sử (TSK-09). */
    private const TRACKED = ['title', 'priority', 'due_at', 'campaign_id', 'estimated_minutes', 'result_summary'];

    public function create(User $user, array $data): Task
    {
        $this->assertCampaignAndParent($data);
        if (! empty($data['assignee_type'])) {
            $this->assertAssignee($user, $data['assignee_type'], (int) ($data['assignee_id'] ?? 0));
        }

        return DB::transaction(function () use ($user, $data) {
            $task = Task::create(array_merge($data, [
                'status' => $data['status'] ?? 'todo',
                'source' => 'manual',
                'created_by' => $user->id,
            ]));
            $this->history($task, $user, 'created', null, $task->title);
            AuditLogger::log('task.created', $task);
            Notifier::taskAssigned($task, $user);

            return $task;
        });
    }

    public function update(Task $task, User $user, array $data): Task
    {
        // Người chỉ có quyền tasks.update_own chỉ sửa được mô tả và kết quả bàn giao.
        if (! $user->hasPermission('tasks.manage')) {
            $data = array_intersect_key($data, array_flip(['description', 'result_summary', 'result_url']));
        }
        unset($data['status'], $data['assignee_type'], $data['assignee_id']);

        if (array_key_exists('campaign_id', $data) || array_key_exists('parent_id', $data)) {
            $this->assertCampaignAndParent(array_merge($task->only('campaign_id', 'parent_id'), $data), $task);
        }

        return DB::transaction(function () use ($task, $user, $data) {
            $task->fill($data);
            foreach (self::TRACKED as $field) {
                if ($task->isDirty($field)) {
                    $this->history($task, $user, $field, $task->getOriginal($field), $task->$field);
                }
            }
            $dirty = array_keys($task->getDirty());
            $task->save();
            if ($dirty) {
                AuditLogger::log('task.updated', $task, ['fields' => $dirty]);
            }

            return $task;
        });
    }

    /** TSK-03: phân công cho nhân viên hoặc Agent (null để bỏ phân công). */
    public function assign(Task $task, User $user, ?string $type, ?int $id): Task
    {
        if ($type) {
            $this->assertAssignee($user, $type, (int) $id);
        }

        return DB::transaction(function () use ($task, $user, $type, $id) {
            $old = $task->assigneeName();
            $task->update(['assignee_type' => $type ?: null, 'assignee_id' => $type ? $id : null]);
            $task->unsetRelation('assigneeUser')->unsetRelation('assigneeAgent');
            $this->history($task, $user, 'assignee', $old, $task->assigneeName());
            AuditLogger::log('task.assigned', $task, ['assignee_type' => $type, 'assignee_id' => $id]);
            Notifier::taskAssigned($task, $user);

            return $task;
        });
    }

    /** TSK-05: chuyển trạng thái theo state machine. */
    public function transition(Task $task, User $user, string $status, ?string $reason = null): Task
    {
        if (! array_key_exists($status, Task::STATUSES)) {
            throw new BusinessRuleException('Trạng thái không hợp lệ.', 'INVALID_STATUS');
        }
        if (! $task->canTransitionTo($status)) {
            throw new BusinessRuleException(
                sprintf('Không thể chuyển từ "%s" sang "%s".', $task->statusLabel(), Task::STATUSES[$status]),
                'INVALID_TRANSITION',
            );
        }
        if ($status === 'blocked' && trim((string) $reason) === '') {
            throw new BusinessRuleException('Cần nhập lý do khi chuyển nhiệm vụ sang "Bị chặn".', 'BLOCKED_REASON_REQUIRED');
        }
        if ($status === 'done') {
            if (! $user->hasPermission('tasks.manage')) {
                throw new BusinessRuleException('Chỉ người quản lý nhiệm vụ mới được nghiệm thu "Hoàn thành".', 'DONE_REQUIRES_MANAGER', 403);
            }
            if ($task->requires_deliverable && trim((string) $task->result_summary) === '') {
                throw new BusinessRuleException('Nhiệm vụ yêu cầu kết quả bàn giao trước khi hoàn thành.', 'DELIVERABLE_REQUIRED');
            }
        }

        return DB::transaction(function () use ($task, $user, $status, $reason) {
            $old = $task->status;
            $task->update([
                'status' => $status,
                'blocked_reason' => $status === 'blocked' ? trim($reason) : null,
            ]);
            $this->history($task, $user, 'status', $old, $status.($status === 'blocked' ? " ({$reason})" : ''));
            AuditLogger::log('task.transitioned', $task, ['from' => $old, 'to' => $status]);

            return $task;
        });
    }

    public function comment(Task $task, User $user, string $body): void
    {
        $task->comments()->create(['user_id' => $user->id, 'body' => $body]);
    }

    private function assertAssignee(User $actor, string $type, int $id): void
    {
        if ($type === 'user') {
            $ok = User::where('id', $id)->where('organization_id', $actor->organization_id)->where('is_active', true)->exists();
            if (! $ok) {
                throw new BusinessRuleException('Người phụ trách không hợp lệ.', 'INVALID_ASSIGNEE');
            }

            return;
        }

        if ($type === 'agent') {
            $agent = Agent::with('provider')->find($id);
            if (! $agent || ! $agent->isUsable()) {
                throw new BusinessRuleException('Agent chưa được bật hoặc chưa có Provider hoạt động.', 'AGENT_UNAVAILABLE');
            }

            return;
        }

        throw new BusinessRuleException('Loại người phụ trách không hợp lệ.', 'INVALID_ASSIGNEE');
    }

    private function assertCampaignAndParent(array $data, ?Task $self = null): void
    {
        $campaignId = $data['campaign_id'] ?? null;
        if ($campaignId && ! Campaign::whereKey($campaignId)->exists()) {
            throw new BusinessRuleException('Chiến dịch không tồn tại.', 'INVALID_CAMPAIGN');
        }

        if (! empty($data['parent_id'])) {
            $parent = Task::find($data['parent_id']);
            if (! $parent || ($self && $parent->id === $self->id)) {
                throw new BusinessRuleException('Nhiệm vụ cha không hợp lệ.', 'INVALID_PARENT');
            }
            if ((int) $parent->campaign_id !== (int) $campaignId) {
                throw new BusinessRuleException('Nhiệm vụ con phải cùng chiến dịch với nhiệm vụ cha.', 'PARENT_CAMPAIGN_MISMATCH');
            }
        }
    }

    private function history(Task $task, User $user, string $field, mixed $old, mixed $new): void
    {
        $fmt = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i') : ($v === null ? null : (string) $v);
        $task->histories()->create([
            'user_id' => $user->id,
            'field' => $field,
            'old_value' => $fmt($old),
            'new_value' => $fmt($new),
        ]);
    }
}
