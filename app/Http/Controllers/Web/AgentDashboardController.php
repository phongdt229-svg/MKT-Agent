<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AiRun;
use App\Support\AgentLiveStatus;
use App\Support\AgentPerformance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Bảng điều khiển đội ngũ Agent AI: ai đang làm gì, hiệu suất, xếp hạng và chi tiết từng Agent. */
class AgentDashboardController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('agents.view');
        $period = $this->periodKey($request);
        [$from, $to] = AgentPerformance::period($period);

        $live = AgentLiveStatus::all($request->user());
        $agents = $live->map(fn ($row) => $row['agent']);
        $stats = AgentPerformance::forAgents($agents, $from, $to);

        return view('agents.dashboard', [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'live' => $live,
            'stats' => $stats,
            'totals' => AgentPerformance::totals($stats),
            'ranking' => $stats->filter(fn ($s) => $s['outputs'] > 0 || $s['runs'] > 0)->sortByDesc('outputs')->keys(),
            'feed' => AiRun::with('agent:id,name,code', 'task:id,title', 'videoProject:id,title', 'plan:id,title')
                ->whereNotNull('agent_id')->latest('id')->limit(12)->get(),
            'labels' => AgentLiveStatus::LABELS,
        ]);
    }

    /** Trạng thái trực tiếp (trang tự gọi lại mỗi 10 giây). */
    public function live(Request $request)
    {
        Gate::authorize('agents.view');
        $live = AgentLiveStatus::all($request->user());

        return response()->json([
            'agents' => $live->map(fn ($row) => [
                'status' => $row['status'],
                'label' => AgentLiveStatus::LABELS[$row['status']],
                'activity' => $row['activity'],
                'since' => $row['since']?->diffForHumans(),
                'open_tasks' => $row['tasks']->count(),
            ]),
            'busy' => $live->whereIn('status', AgentLiveStatus::BUSY)->count(),
            'online' => $live->where('status', '!=', 'offline')->count(),
            'updated_at' => now()->format('H:i:s'),
        ]);
    }

    public function show(Request $request, Agent $agent)
    {
        Gate::authorize('agents.view');
        $period = $this->periodKey($request);
        [$from, $to] = AgentPerformance::period($period);
        $live = AgentLiveStatus::all($request->user())->get($agent->id);

        return view('agents.performance', [
            'agent' => $agent->load('provider'),
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'live' => $live,
            'stats' => AgentPerformance::detail($agent, $from, $to),
            'labels' => AgentLiveStatus::LABELS,
        ]);
    }

    private function periodKey(Request $request): string
    {
        $p = (string) $request->query('period', '7d');

        return array_key_exists($p, AgentPerformance::PERIODS) ? $p : '7d';
    }
}
