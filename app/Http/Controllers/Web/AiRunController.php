<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AiRun;
use App\Support\UsageReport;
use Illuminate\Http\Request;

class AiRunController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = AiRun::with('agent:id,name', 'provider:id,name', 'requester:id,name', 'plan:id,title', 'videoProject:id,title')->latest('id');
        if (! $user->hasPermission('reports.view') && ! $user->hasPermission('approvals.decide')) {
            $query->where('requested_by', $user->id);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return view('ai.runs', [
            'runs' => $query->paginate(25)->withQueryString(),
            'report' => $user->hasPermission('reports.view') ? UsageReport::build(30) : null,
        ]);
    }

    public function show(Request $request, AiRun $run)
    {
        $user = $request->user();
        abort_unless((int) $run->requested_by === $user->id || $user->hasPermission('reports.view')
            || $user->hasPermission('approvals.decide') || $user->hasPermission('ai.plan'), 403);

        return view('ai.run', ['run' => $run->load('agent', 'provider', 'requester', 'plan', 'videoProject', 'campaign')]);
    }
}
