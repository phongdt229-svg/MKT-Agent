<?php

namespace App\Support;

use App\Models\AiPlan;
use App\Models\Approval;
use App\Models\SocialPost;
use App\Models\Task;
use App\Models\User;
use App\Models\VideoProject;
use App\Notifications\AppNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Gửi thông báo nội bộ cho đúng người, đúng lúc.
 * Chỉ gửi sau khi giao dịch DB thành công; lỗi gửi thông báo không bao giờ làm hỏng nghiệp vụ chính.
 */
final class Notifier
{
    /** @param  iterable<User>|User|null  $users */
    public static function send(iterable|User|null $users, string $kind, string $title, string $body, ?string $url = null, string $icon = '🔔', array $meta = []): void
    {
        $list = collect($users instanceof User ? [$users] : ($users ?? []))
            ->filter(fn ($u) => $u instanceof User && $u->is_active)->unique('id')->values();
        if ($list->isEmpty()) {
            return;
        }
        DB::afterCommit(function () use ($list, $kind, $title, $body, $url, $icon, $meta) {
            try {
                Notification::send($list, new AppNotice($kind, $title, mb_substr($body, 0, 500), $url, $icon, $meta));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** Người được quyền phê duyệt trong tổ chức (trừ người gửi đề xuất — không tự duyệt). */
    public static function approvers(int $organizationId, ?int $except = null): Collection
    {
        return User::inOrganization($organizationId)->where('is_active', true)->get()
            ->filter(fn (User $u) => $u->hasPermission('approvals.decide') && $u->id !== $except)->values();
    }

    /** Admin + Marketing Manager: nhận cảnh báo ngân sách. */
    public static function managers(int $organizationId): Collection
    {
        return User::inOrganization($organizationId)->where('is_active', true)->whereIn('role', ['admin', 'manager'])->get();
    }

    // ───────────── Phê duyệt ─────────────

    public static function approvalRequested(Approval $approval): void
    {
        [$what, $title, $url] = self::subjectInfo($approval);
        $requester = $approval->requested_by ? User::find($approval->requested_by) : null;
        self::send(
            self::approvers($approval->organization_id, $approval->requested_by),
            'approval_requested',
            "Cần duyệt {$what}: {$title}",
            ($requester?->name ?? 'Hệ thống').' đã gửi '.$what.' chờ bạn phê duyệt.',
            $url, '✅', ['approval_id' => $approval->id],
        );
    }

    public static function approvalDecided(Approval $approval, User $decider, string $action, ?string $comment = null): void
    {
        if (! $approval->requested_by || $approval->requested_by === $decider->id) {
            return;
        }
        [$what, $title, $url] = self::subjectInfo($approval);
        [$verb, $icon] = match ($action) {
            'approve' => ['đã DUYỆT', '🎉'],
            'reject' => ['đã TỪ CHỐI', '⛔'],
            default => ['yêu cầu CHỈNH SỬA', '✏️'],
        };
        self::send(
            User::find($approval->requested_by), 'approval_decided',
            ucfirst($what)." {$verb}: {$title}",
            $decider->name." {$verb} {$what} của bạn.".($comment ? ' Nhận xét: “'.$comment.'”' : ''),
            $url, $icon, ['approval_id' => $approval->id, 'action' => $action],
        );
    }

    /** @return array{string,string,?string} [loại, tiêu đề, link] */
    private static function subjectInfo(Approval $approval): array
    {
        $subject = $approval->subject()->withoutGlobalScopes()->first();

        return match (true) {
            $subject instanceof VideoProject => ['video', $subject->title, route('studio.show', $subject)],
            $subject instanceof SocialPost => ['bài đăng', $subject->title, route('posts.show', $subject)],
            $subject instanceof AiPlan => ['kế hoạch AI', $subject->title ?? 'Kế hoạch #'.$subject->id, route('ai.plans.show', $subject)],
            default => ['đề xuất', '#'.$approval->id, route('approvals.index')],
        };
    }

    // ───────────── Video ─────────────

    public static function video(VideoProject $video, string $kind, string $title, string $body, string $icon): void
    {
        $users = collect([$video->requested_by ? User::find($video->requested_by) : null]);
        if ($kind !== 'video_render_failed') { // người duyệt cũng cần biết kết quả đăng
            $approval = $video->latestApproval();
            if ($approval?->decided_by) {
                $users->push(User::find($approval->decided_by));
            }
        }
        self::send($users->filter(), $kind, $title, $body, route('studio.show', $video), $icon, ['video_project_id' => $video->id]);
    }

    // ───────────── Bài đăng ảnh / chữ ─────────────

    public static function post(SocialPost $post, string $kind, string $title, string $body, string $icon): void
    {
        $users = collect([$post->created_by ? User::find($post->created_by) : null]);
        $approval = $post->latestApproval();
        if ($approval?->decided_by) {
            $users->push(User::find($approval->decided_by));
        }
        self::send($users->filter(), $kind, $title, $body, route('posts.show', $post), $icon, ['social_post_id' => $post->id]);
    }

    // ───────────── Nhiệm vụ ─────────────

    public static function taskAssigned(Task $task, ?User $actor): void
    {
        if ($task->assignee_type !== 'user' || ! $task->assignee_id || $task->assignee_id === $actor?->id) {
            return;
        }
        self::send(
            User::find($task->assignee_id), 'task_assigned',
            'Bạn được giao nhiệm vụ: '.$task->title,
            ($actor?->name ?? 'AI Manager').' đã giao cho bạn'.($task->due_at ? ', hạn '.$task->due_at->format('d/m/Y H:i') : '').'.',
            route('tasks.show', $task), '📌', ['task_id' => $task->id],
        );
    }

    public static function deliverableReady(Task $task, string $agentName): void
    {
        self::send(
            $task->created_by ? User::find($task->created_by) : null, 'deliverable_ready',
            'Agent đã làm xong: '.$task->title,
            $agentName.' đã nộp kết quả, chờ bạn kiểm tra và nghiệm thu.',
            route('tasks.show', $task), '🤖', ['task_id' => $task->id],
        );
    }

    public static function taskOverdue(Task $task): void
    {
        $users = collect([$task->created_by ? User::find($task->created_by) : null]);
        if ($task->assignee_type === 'user' && $task->assignee_id) {
            $users->push(User::find($task->assignee_id));
        }
        self::send(
            $users->filter(), 'task_overdue',
            'Quá hạn: '.$task->title,
            'Nhiệm vụ đã quá hạn từ '.$task->due_at?->format('d/m/Y H:i').' và chưa hoàn thành.',
            route('tasks.show', $task), '⏰', ['task_id' => $task->id, 'date' => now()->toDateString()],
        );
    }
}
