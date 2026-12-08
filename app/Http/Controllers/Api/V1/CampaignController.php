<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\CampaignRequest;
use App\Models\Campaign;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('campaigns.view');

        $query = Campaign::query()->withCount('tasks')->latest('id');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($q = $request->query('q')) {
            $query->where('name', 'like', '%'.$q.'%');
        }

        return ApiResponse::ok($query->paginate(min((int) $request->query('per_page', 20), 100)));
    }

    public function store(CampaignRequest $request)
    {
        $campaign = Campaign::create($request->validated() + [
            'created_by' => $request->user()->id,
            'owner_id' => $request->validated('owner_id') ?? $request->user()->id,
        ]);
        AuditLogger::log('campaign.created', $campaign);

        return ApiResponse::ok($campaign, 201);
    }

    public function show(Campaign $campaign)
    {
        Gate::authorize('campaigns.view');

        return ApiResponse::ok($campaign->loadCount('tasks')->load('owner:id,name'));
    }

    public function update(CampaignRequest $request, Campaign $campaign)
    {
        $campaign->update($request->validated());
        AuditLogger::log('campaign.updated', $campaign, ['fields' => array_keys($request->validated())]);

        return ApiResponse::ok($campaign);
    }

    /** "Đóng" chiến dịch: chuyển sang lưu trữ, không xóa dữ liệu liên quan. */
    public function destroy(Campaign $campaign)
    {
        Gate::authorize('campaigns.manage');
        $campaign->update(['status' => 'archived']);
        AuditLogger::log('campaign.archived', $campaign);

        return ApiResponse::ok($campaign);
    }
}
