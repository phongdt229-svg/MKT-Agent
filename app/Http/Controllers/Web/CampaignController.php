<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\CampaignRequest;
use App\Models\Campaign;
use App\Models\Task;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('campaigns.view');
        $query = Campaign::withCount('tasks')->with('owner:id,name')->latest('id');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($q = $request->query('q')) {
            $query->where('name', 'like', "%{$q}%");
        }

        return view('campaigns.index', ['campaigns' => $query->paginate(15)->withQueryString()]);
    }

    public function create(Request $request)
    {
        Gate::authorize('campaigns.manage');

        return view('campaigns.form', ['campaign' => new Campaign(['status' => 'draft', 'currency' => 'VND']), 'users' => User::inOrganization($request->user()->organization_id)->get()]);
    }

    public function store(CampaignRequest $request)
    {
        $campaign = Campaign::create($request->validated() + [
            'created_by' => $request->user()->id,
            'owner_id' => $request->validated('owner_id') ?? $request->user()->id,
        ]);
        AuditLogger::log('campaign.created', $campaign);

        return redirect()->route('campaigns.show', $campaign)->with('success', 'Đã tạo chiến dịch.');
    }

    public function show(Request $request, Campaign $campaign)
    {
        Gate::authorize('campaigns.view');
        $tasks = Task::visibleTo($request->user())->where('campaign_id', $campaign->id)
            ->with('assigneeUser:id,name', 'assigneeAgent:id,name')->orderBy('status')->orderBy('due_at')->get();

        return view('campaigns.show', [
            'campaign' => $campaign->load('owner:id,name'),
            'tasks' => $tasks,
            'plans' => $campaign->plans()->latest('id')->get(),
            'perf' => \App\Services\Marketing\CampaignPerformance::build($campaign),
        ]);
    }

    public function edit(Request $request, Campaign $campaign)
    {
        Gate::authorize('campaigns.manage');

        return view('campaigns.form', ['campaign' => $campaign, 'users' => User::inOrganization($request->user()->organization_id)->get()]);
    }

    public function update(CampaignRequest $request, Campaign $campaign)
    {
        $campaign->update($request->validated());
        AuditLogger::log('campaign.updated', $campaign, ['fields' => array_keys($campaign->getChanges())]);

        return redirect()->route('campaigns.show', $campaign)->with('success', 'Đã cập nhật chiến dịch.');
    }

    public function destroy(Campaign $campaign)
    {
        Gate::authorize('campaigns.manage');
        $campaign->update(['status' => 'archived']);
        AuditLogger::log('campaign.archived', $campaign);

        return redirect()->route('campaigns.index')->with('success', 'Đã chuyển chiến dịch sang lưu trữ.');
    }
}
