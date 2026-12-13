<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AiPlan;
use App\Models\AiRun;
use App\Models\Approval;
use App\Models\Task;
use App\Models\User;
use App\Models\VideoProject;
use App\Support\OfficeTheme;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * "Văn phòng AI" 3D: mô phỏng trực quan Agent và nhân sự đang làm việc,
 * dựa trên dữ liệu nhiệm vụ và AI Run thật.
 */
class OfficeController extends Controller
{
    public const STATUS_LABELS = [
        'working' => 'Đang làm việc',
        'thinking' => 'Đang lập kế hoạch',
        'reviewing' => 'Chờ kiểm tra',
        'blocked' => 'Bị chặn',
        'idle' => 'Đang rảnh',
        'offline' => 'Đã tắt',
    ];

    public function index(Request $request)
    {
        $preview = $request->query('theme');

        return view('office.index', [
            'labels' => self::STATUS_LABELS,
            'theme' => OfficeTheme::resolve(now('Asia/Ho_Chi_Minh'), is_string($preview) ? $preview : null),
            'themeOptions' => OfficeTheme::options(),
        ]);
    }

    public function state(Request $request)
    {
        $user = $request->user();
        $openTasks = Task::visibleTo($user)->whereIn('status', ['todo', 'in_progress', 'review', 'blocked'])
            ->with('campaign:id,name')->orderBy('due_at')->get();

        $activeRuns = AiRun::whereIn('status', ['queued', 'running'])->with('plan:id,title', 'videoProject:id,title', 'task:id,title')->get();
        $videos = VideoProject::whereIn('status', ['rendering', 'publishing', 'pending_approval'])->orderBy('id')->get(['id', 'title', 'status']);
        $managerCode = config('ai.manager_agent_code');

        $agents = Agent::with('provider')->orderBy('id')->get()->map(function (Agent $a) use ($openTasks, $activeRuns, $managerCode, $videos) {
            $tasks = $openTasks->where('assignee_type', 'agent')->where('assignee_id', $a->id);
            $runs = $activeRuns->where('agent_id', $a->id);
            $status = ! $a->isUsable() ? 'offline'
                : ($runs->isNotEmpty() ? 'thinking' : $this->statusFromTasks($tasks));
            $activity = null;
            if ($runs->isNotEmpty()) {
                $run = $runs->first();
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
                        $activity = ($prefix ?? ($vs === 'publishing' ? 'Đang đăng fanpage: ' : 'Chờ duyệt đăng: ')).$v->title;
                        break;
                    }
                }
            }

            return [
                'key' => 'agent-'.$a->id,
                'kind' => 'agent',
                'code' => $a->code,
                // Khu làm việc trong văn phòng 3D: trường quay (Phòng sản xuất video) hoặc Creative Lab
                'zone' => in_array($a->code, [config('studio.script_agent_code'), config('studio.video_agent_code'), config('studio.publisher_agent_code')], true) ? 'studio' : 'lab',
                'is_manager' => $a->code === $managerCode,
                'name' => $a->name,
                'role' => $a->role,
                'model' => $a->effectiveModel(),
                'status' => $status,
                'activity' => $activity ?? $this->activity($tasks),
                'tasks' => $this->taskList($tasks),
                'url' => route('agents.edit', $a),
            ];
        });

        $people = User::inOrganization($user->organization_id)->get()->map(function (User $u) use ($openTasks) {
            $tasks = $openTasks->where('assignee_type', 'user')->where('assignee_id', $u->id);

            return [
                'key' => 'user-'.$u->id,
                'kind' => 'user',
                'code' => null,
                'zone' => 'team',
                'is_manager' => false,
                'name' => $u->name,
                'role' => $u->roleLabel(),
                'model' => null,
                'status' => $this->statusFromTasks($tasks),
                'activity' => $this->activity($tasks),
                'tasks' => $this->taskList($tasks),
                'url' => route('tasks.index', ['assignee' => 'user:'.$u->id]),
            ];
        });

        return response()->json([
            'members' => $agents->concat($people)->values(),
            'summary' => [
                'running_runs' => $activeRuns->count(),
                'generating_plans' => AiPlan::whereIn('status', ['generating', 'changes_requested'])->count(),
                'pending_approvals' => Approval::where('status', 'pending')->count(),
                'videos_in_production' => VideoProject::whereIn('status', ['scripting', 'rendering', 'publishing'])->count(),
                'open_tasks' => $openTasks->count(),
                'overdue_tasks' => $openTasks->filter->isOverdue()->count(),
            ],
            'updated_at' => now()->toIso8601String(),
        ]);
    }

    private function statusFromTasks(Collection $tasks): string
    {
        return match (true) {
            $tasks->contains('status', 'in_progress') => 'working',
            $tasks->contains('status', 'blocked') => 'blocked',
            $tasks->contains('status', 'review') => 'reviewing',
            default => 'idle',
        };
    }

    private function activity(Collection $tasks): ?string
    {
        foreach (['in_progress' => 'Đang làm', 'blocked' => 'Bị chặn', 'review' => 'Chờ kiểm tra', 'todo' => 'Sắp làm'] as $status => $prefix) {
            if ($task = $tasks->firstWhere('status', $status)) {
                return $prefix.': '.$task->title;
            }
        }

        return null;
    }

    private function taskList(Collection $tasks): array
    {
        return $tasks->take(6)->map(fn (Task $t) => [
            'title' => $t->title,
            'status' => $t->statusLabel(),
            'campaign' => $t->campaign?->name,
            'overdue' => $t->isOverdue(),
            'url' => route('tasks.show', $t),
        ])->values()->all();
    }
}
