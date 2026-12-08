<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('approvals.decide') || $user->hasPermission('ai.plan') || $user->hasPermission('studio.produce'), 403);

        $status = $request->query('status', 'pending');
        $query = Approval::with('subject', 'requester:id,name', 'decider:id,name')->latest('id');
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if (! $user->hasPermission('approvals.decide')) {
            $query->where('requested_by', $user->id);
        }

        return view('approvals.index', ['approvals' => $query->paginate(20)->withQueryString(), 'status' => $status]);
    }
}
