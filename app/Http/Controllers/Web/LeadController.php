<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Lead;
use App\Models\LeadForm;
use App\Services\AuditLogger;
use App\Services\Marketing\CampaignPerformance;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeLeads($request);
        $status = array_key_exists((string) $request->query('status'), Lead::STATUSES) ? $request->query('status') : null;

        return view('leads.index', [
            'leads' => Lead::with('campaign:id,name', 'form:id,title')->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(30)->withQueryString(),
            'status' => $status,
            'forms' => LeadForm::withCount('leads')->with('campaign:id,name')->latest('id')->get(),
            'campaigns' => Campaign::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeForm(Request $request)
    {
        $this->authorizeLeads($request);
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'intro' => 'nullable|string|max:500',
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('organization_id', $request->user()->organization_id)],
        ], [], ['title' => 'tiêu đề', 'intro' => 'lời giới thiệu']);
        $form = LeadForm::create($data + ['code' => Str::random(8)]);
        AuditLogger::log('lead_form.created', $form);

        return redirect()->route('leads.index')->with('success', 'Đã tạo form.');
    }

    public function toggleForm(Request $request, LeadForm $form)
    {
        $this->authorizeLeads($request);
        $form->update(['enabled' => ! $form->enabled]);
        AuditLogger::log('lead_form.toggled', $form, ['enabled' => $form->enabled]);

        return redirect()->route('leads.index')->with('success', $form->enabled ? 'Đã bật form.' : 'Đã tắt form.');
    }

    public function update(Request $request, Lead $lead)
    {
        $this->authorizeLeads($request);
        $lead->update($request->validate(['status' => ['required', Rule::in(array_keys(Lead::STATUSES))]]));
        AuditLogger::log('lead.status_changed', $lead, ['status' => $lead->status]);

        return back()->with('success', 'Đã cập nhật.');
    }

    public function destroy(Request $request, Lead $lead)
    {
        $this->authorizeLeads($request);
        AuditLogger::log('lead.deleted', $lead);
        $lead->delete();

        return back()->with('success', 'Đã xóa khách.');
    }

    /** Phân tích theo nguồn và theo chiến dịch (cộng dồn toàn thời gian). */
    public function channels(Request $request)
    {
        abort_unless($request->user()->hasPermission('reports.view') || $request->user()->hasPermission('campaigns.manage'), 403);

        $clicks = \App\Models\TrackedLink::selectRaw('utm_source as source, sum(clicks) as total')->groupBy('utm_source')->pluck('total', 'source');
        $leads = Lead::selectRaw("coalesce(source, '') as source, count(*) as total, sum(case when status = 'won' then 1 else 0 end) as won")
            ->groupByRaw("coalesce(source, '')")->get()->keyBy('source');
        $sources = $clicks->keys()->concat($leads->keys())->unique()->map(function ($s) use ($clicks, $leads) {
            $c = (int) ($clicks[$s] ?? 0);
            $l = (int) ($leads[$s]->total ?? 0);

            return ['source' => $s === '' ? 'Không rõ' : $s, 'clicks' => $c, 'leads' => $l, 'won' => (int) ($leads[$s]->won ?? 0),
                'rate' => $c > 0 ? round($l / $c * 100, 1) : null];
        })->sortByDesc('leads')->values();

        $campaigns = Campaign::orderBy('name')->get()->map(function (Campaign $campaign) {
            $perf = CampaignPerformance::build($campaign);
            $count = Lead::where('campaign_id', $campaign->id)->count();

            return ['campaign' => $campaign, 'clicks' => $perf['totals']['link_clicks'], 'leads' => $count,
                'won' => Lead::where('campaign_id', $campaign->id)->where('status', 'won')->count(),
                'cost' => $perf['cost']['total'], 'cpl' => $count > 0 && $perf['cost']['total'] > 0 ? (int) round($perf['cost']['total'] / $count) : null];
        })->filter(fn ($r) => $r['clicks'] || $r['leads'] || $r['cost'])->sortByDesc('leads')->values();

        return view('reports.channels', compact('sources', 'campaigns'));
    }

    private function authorizeLeads(Request $request): void
    {
        $u = $request->user();
        abort_unless($u->hasPermission('campaigns.manage') || $u->hasPermission('approvals.decide'), 403);
    }
}
