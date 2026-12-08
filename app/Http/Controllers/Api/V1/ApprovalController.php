<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApprovalController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('approvals.decide') || $user->hasPermission('ai.plan'), 403);

        $query = Approval::with('subject', 'requester:id,name')->latest('id');
        $query->where('status', $request->query('status', 'pending'));
        if (! $user->hasPermission('approvals.decide')) {
            $query->where('requested_by', $user->id); // người gửi chỉ thấy đề xuất của mình
        }

        return ApiResponse::ok($query->paginate(min((int) $request->query('per_page', 20), 100)));
    }

    public function decision(Request $request, Approval $approval)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(ApprovalService::ACTIONS)],
            'comment' => 'nullable|string|max:5000',
        ]);

        $user = $request->user();
        if ($data['action'] === 'comment') {
            abort_unless($user->hasPermission('approvals.decide') || (int) $approval->requested_by === $user->id, 403);
        }

        $result = $this->approvals->decide($approval, $user, $data['action'], $data['comment'] ?? null);

        return ApiResponse::ok($result->load('events.actor:id,name'));
    }
}
