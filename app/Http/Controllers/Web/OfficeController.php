<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AiPlan;
use App\Models\Approval;
use App\Models\Task;
use App\Models\User;
use App\Models\VideoProject;
use App\Support\AgentLiveStatus;
use App\Support\OfficeTheme;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * "Văn phòng AI" 3D: mô phỏng trực quan Agent và nhân sự đang làm việc,
 * dựa trên dữ liệu nhiệm vụ và AI Run thật.
 */
class OfficeController extends Controller
{
    public const STATUS_LABELS = AgentLiveStatus::LABELS;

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
        $openTasks = AgentLiveStatus::openTasks($user);
        $activeRuns = AgentLiveStatus::activeRuns();
        $managerCode = config('ai.manager_agent_code');
        $studioCodes = [config('studio.script_agent_code'), config('studio.video_agent_code'), config('studio.publisher_agent_code')];

        $agents = AgentLiveStatus::all($user, $openTasks, $activeRuns)->values()->map(fn (array $row) => [
            'key' => 'agent-'.$row['agent']->id,
            'kind' => 'agent',
            'code' => $row['agent']->code,
            // Khu làm việc trong văn phòng 3D: trường quay (Phòng sản xuất video) hoặc Creative Lab
            'zone' => in_array($row['agent']->code, $studioCodes, true) ? 'studio' : 'lab',
            'is_manager' => $row['agent']->code === $managerCode,
            'name' => $row['agent']->name,
            'role' => $row['agent']->role,
            'model' => $row['agent']->effectiveModel(),
            'status' => $row['status'],
            'activity' => $row['activity'],
            'tasks' => $this->taskList($row['tasks']),
            'url' => route('agents.edit', $row['agent']),
        ]);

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
                'status' => AgentLiveStatus::statusFromTasks($tasks),
                'activity' => AgentLiveStatus::activity($tasks),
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
