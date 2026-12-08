<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AiRun;
use App\Models\Approval;
use App\Models\Campaign;
use App\Models\Task;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $tasks = Task::visibleTo($user);

        return view('dashboard', [
            'activeCampaigns' => Campaign::whereIn('status', ['planning', 'active'])->latest('id')->take(5)->get(),
            'campaignCount' => Campaign::whereNotIn('status', ['archived'])->count(),
            'openTasks' => (clone $tasks)->whereNotIn('status', ['done', 'cancelled'])->count(),
            'overdueTasks' => (clone $tasks)->where('due_at', '<', now())->whereNotIn('status', ['done', 'cancelled'])
                ->with('campaign:id,name')->orderBy('due_at')->take(8)->get(),
            'myTasks' => Task::where('assignee_type', 'user')->where('assignee_id', $user->id)
                ->whereNotIn('status', ['done', 'cancelled'])->orderBy('due_at')->take(8)->get(),
            'pendingApprovals' => $user->hasPermission('approvals.decide') ? Approval::where('status', 'pending')->count() : null,
            'runsThisMonth' => AiRun::where('created_at', '>=', now()->startOfMonth())->count(),
            'costThisMonth' => (float) AiRun::where('created_at', '>=', now()->startOfMonth())->sum('estimated_cost'),
        ]);
    }
}
