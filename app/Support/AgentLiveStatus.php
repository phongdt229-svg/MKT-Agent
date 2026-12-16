<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\AiRun;
use App\Models\Task;
use App\Models\User;
use App\Models\VideoProject;
use Illuminate\Support\Collection;

/**
 * Trạng thái làm việc hiện tại của từng Agent, tính từ dữ liệu thật:
 * AI Run đang chạy, nhiệm vụ được giao, video đang dựng / chờ đăng.
 * Dùng chung cho Văn phòng AI (3D) và Bảng điều khiển Agent để hai nơi luôn khớp nhau.
 */
class AgentLiveStatus
{
    public const LABELS = [
        'working' => 'Đang làm việc',
        'thinking' => 'Đang lập kế hoạch',
        'reviewing' => 'Chờ kiểm tra',
        'blocked' => 'Bị chặn',
        'idle' => 'Đang rảnh',
        'offline' => 'Đã tắt',
    ];

    /** Trạng thái được coi là "đang bận" khi đếm số Agent đang làm việc. */
    public const BUSY = ['working', 'thinking'];

    /** Nhiệm vụ đang mở mà người dùng được xem. */
    public static function openTasks(User $user): Collection
    {
        return Task::visibleTo($user)->whereIn('status', ['todo', 'in_progress', 'review', 'blocked'])
            ->with('campaign:id,name')->orderBy('due_at')->get();
    }

    public static function activeRuns(): Collection
    {
        return AiRun::whereIn('status', ['queued', 'running'])
            ->with('plan:id,title', 'videoProject:id,title', 'task:id,title')->get();
    }

    /**
     * @return Collection<int, array{agent: Agent, status: string, activity: ?string, tasks: Collection, runs: Collection, since: ?\Carbon\CarbonInterface}>
     */
    public static function all(User $user, ?Collection $openTasks = null, ?Collection $activeRuns = null): Collection
    {
        $openTasks ??= self::openTasks($user);
        $activeRuns ??= self::activeRuns();
        $videos = VideoProject::whereIn('status', ['rendering', 'publishing', 'pending_approval'])->orderBy('id')->get(['id', 'title', 'status', 'updated_at']);

        return Agent::with('provider')->orderBy('id')->get()->map(function (Agent $a) use ($openTasks, $activeRuns, $videos) {
            $tasks = $openTasks->where('assignee_type', 'agent')->where('assignee_id', $a->id)->values();
            $runs = $activeRuns->where('agent_id', $a->id)->values();
            $status = ! $a->isUsable() ? 'offline'
                : ($runs->isNotEmpty() ? 'thinking' : self::statusFromTasks($tasks));
            $activity = null;
            $since = null;
            if ($runs->isNotEmpty()) {
                $run = $runs->first();
                $since = $run->started_at ?? $run->created_at;
                $activity = match (true) {
                    $run->task !== null => 'Đang thực hiện: '.$run->task->title,
                    $run->videoProject !== null => 'Đang viết kịch bản: '.$run->videoProject->title,
                    default => 'Đang lập kế hoạch: '.($run->plan?->title ?? 'yêu cầu mới'),
                };
                if ($run->task !== null && $a->isUsable()) {
                    $status = 'working';
                }
            }

            // Phòng sản xuất: Đạo diễn phim AI & Quản lý Fanpage
            if ($a->isUsable() && $runs->isEmpty()) {
                [$videoStatus, $prefix] = match ($a->code) {
                    config('studio.video_agent_code') => [['rendering' => 'working'], 'Đang làm phim: '],
                    config('studio.publisher_agent_code') => [['publishing' => 'working', 'pending_approval' => 'reviewing'], null],
                    default => [[], null],
                };
                foreach ($videoStatus as $vs => $officeStatus) {
                    if ($v = $videos->firstWhere('status', $vs)) {
                        $status = $officeStatus;
                        $since = $v->updated_at;
                        $activity = ($prefix ?? ($vs === 'publishing' ? 'Đang đăng fanpage: ' : 'Chờ duyệt đăng: ')).$v->title;
                        break;
                    }
                }
            }

            return [
                'agent' => $a,
                'status' => $status,
                'activity' => $activity ?? self::activity($tasks),
                'tasks' => $tasks,
                'runs' => $runs,
                'since' => $since,
            ];
        })->keyBy(fn ($row) => $row['agent']->id);
    }

    public static function statusFromTasks(Collection $tasks): string
    {
        return match (true) {
            $tasks->contains('status', 'in_progress') => 'working',
            $tasks->contains('status', 'blocked') => 'blocked',
            $tasks->contains('status', 'review') => 'reviewing',
            default => 'idle',
        };
    }

    public static function activity(Collection $tasks): ?string
    {
        foreach (['in_progress' => 'Đang làm', 'blocked' => 'Bị chặn', 'review' => 'Chờ kiểm tra', 'todo' => 'Sắp làm'] as $status => $prefix) {
            if ($task = $tasks->firstWhere('status', $status)) {
                return $prefix.': '.$task->title;
            }
        }

        return null;
    }
}
