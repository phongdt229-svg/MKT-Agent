<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignKpi;
use App\Models\SocialPost;
use App\Models\VideoProject;
use App\Services\Marketing\CampaignPerformance;
use App\Services\Marketing\ContentInsights;
use App\Services\Marketing\PostMetricsService;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Hiệu quả nội dung (số liệu bài đăng) và KPI chiến dịch. */
class PerformanceController extends Controller
{
    private static function canSee($user): bool
    {
        return $user->hasPermission('reports.view') || $user->hasPermission('studio.produce') || $user->hasPermission('approvals.decide');
    }

    /** Báo cáo hiệu quả các bài đã đăng trong khoảng thời gian. */
    public function index(Request $request)
    {
        abort_unless(self::canSee($request->user()), 403);
        $days = in_array((int) $request->query('days'), [7, 30, 90, 365], true) ? (int) $request->query('days') : 30;
        $campaignId = $request->integer('campaign_id') ?: null;

        $published = fn (string $model) => $model::with('campaign:id,name', 'socialAccount:id,name')
            ->where('status', 'published')->where('published_at', '>=', now()->subDays($days))
            ->when($campaignId, fn ($q) => $q->where('campaign_id', $campaignId))
            ->get();
        $videos = $published(VideoProject::class)->concat($published(SocialPost::class));
        $kind = in_array($request->query('kind'), ['video', 'post'], true) ? $request->query('kind') : null;
        if ($kind) {
            $videos = $videos->filter(fn ($v) => ($v instanceof SocialPost) === ($kind === 'post'));
        }

        $m = fn ($v, $k) => (int) ($v->metrics[$k] ?? 0);
        $rows = $videos->map(fn ($v) => [
            'video' => $v,
            'url' => $v instanceof SocialPost ? route('posts.show', $v) : route('studio.show', $v),
            'kind' => $v instanceof SocialPost ? $v->typeLabel() : '🎬 Video',
            'views' => $m($v, 'views'), 'reach' => $m($v, 'reach'),
            'engagements' => $m($v, 'reactions') + $m($v, 'comments') + $m($v, 'shares'),
            'comments' => $m($v, 'comments'), 'shares' => $m($v, 'shares'),
            'avg_watch' => $v->metrics['avg_watch_seconds'] ?? null,
        ])->map(fn ($r) => $r + ['rate' => $r['reach'] ? round($r['engagements'] / $r['reach'] * 100, 2) : null]);

        $sort = in_array($request->query('sort'), ['views', 'reach', 'engagements', 'rate', 'published'], true) ? $request->query('sort') : 'views';
        $rows = $sort === 'published' ? $rows->sortByDesc(fn ($r) => $r['video']->published_at) : $rows->sortByDesc($sort);

        $totals = [
            'posts' => $rows->count(),
            'views' => $rows->sum('views'), 'reach' => $rows->sum('reach'), 'engagements' => $rows->sum('engagements'),
        ];
        $totals['rate'] = $totals['reach'] ? round($totals['engagements'] / $totals['reach'] * 100, 2) : null;

        return view('reports.performance', [
            'insights' => ContentInsights::build($rows), 'simulated' => $rows->contains(fn ($r) => ($r['video']->metrics['source'] ?? null) === 'mock'),
            'rows' => $rows->values(), 'totals' => $totals, 'days' => $days, 'sort' => $sort, 'kind' => $kind,
            'campaigns' => Campaign::orderBy('name')->get(['id', 'name']), 'campaignId' => $campaignId,
            'byCampaign' => $rows->groupBy(fn ($r) => $r['video']->campaign?->name ?? 'Không gắn chiến dịch')
                ->map(fn ($g) => ['posts' => $g->count(), 'views' => $g->sum('views'), 'engagements' => $g->sum('engagements')])
                ->sortByDesc('views'),
        ]);
    }

    /** Lấy số liệu mới ngay cho một bài (nút "Cập nhật số liệu"). */
    public function refresh(Request $request, VideoProject $video, PostMetricsService $metrics)
    {
        return $this->refreshItem($request, $video, $metrics);
    }

    /** Như refresh(), cho bài đăng chữ / ảnh / album. */
    public function refreshPost(Request $request, SocialPost $post, PostMetricsService $metrics)
    {
        return $this->refreshItem($request, $post, $metrics);
    }

    private function refreshItem(Request $request, VideoProject|SocialPost $video, PostMetricsService $metrics)
    {
        abort_unless(self::canSee($request->user()), 403);
        abort_unless($video->status === 'published', 409, 'Bài chưa được đăng.');
        if ($video->metrics_synced_at && $video->metrics_synced_at->gt(now()->subMinutes(2))) {
            return back()->with('success', 'Số liệu vừa được cập nhật, thử lại sau ít phút.');
        }
        $data = $metrics->sync($video);

        return back()->with($data !== null ? 'success' : 'error', $data !== null ? 'Đã cập nhật số liệu bài đăng.' : ($video->fresh()->metrics_error ?: 'Không lấy được số liệu.'));
    }

    // ───────────── KPI chiến dịch ─────────────

    public function storeKpi(Request $request, Campaign $campaign)
    {
        Gate::authorize('campaigns.manage');
        $data = $this->kpiData($request, true);
        $kpi = $campaign->kpis()->create($data + ['organization_id' => $campaign->organization_id, 'updated_by' => $request->user()->id]);
        AuditLogger::log('campaign.kpi_created', $campaign, ['metric' => $kpi->metric, 'target' => $kpi->target]);
        CampaignPerformance::checkAchievements($campaign);

        return redirect()->to(route('campaigns.show', $campaign).'#kpi')->with('success', "Đã thêm KPI “{$kpi->name()}”.");
    }

    public function updateKpi(Request $request, Campaign $campaign, CampaignKpi $kpi)
    {
        abort_unless($kpi->campaign_id === $campaign->id, 404);
        // Người cập nhật số liệu thực tế (khách tiềm năng, đơn…) có thể là Manager / Team Leader
        Gate::authorize('campaigns.manage');
        $before = $kpi->only('target', 'manual_actual');
        $kpi->update($this->kpiData($request, false) + ['updated_by' => $request->user()->id]);
        AuditLogger::log('campaign.kpi_updated', $campaign, ['metric' => $kpi->metric, 'before' => $before, 'after' => $kpi->only('target', 'manual_actual')]);
        CampaignPerformance::checkAchievements($campaign);

        return redirect()->to(route('campaigns.show', $campaign).'#kpi')->with('success', "Đã cập nhật KPI “{$kpi->name()}”.");
    }

    public function destroyKpi(Request $request, Campaign $campaign, CampaignKpi $kpi)
    {
        abort_unless($kpi->campaign_id === $campaign->id, 404);
        Gate::authorize('campaigns.manage');
        AuditLogger::log('campaign.kpi_deleted', $campaign, ['metric' => $kpi->metric]);
        $kpi->delete();

        return redirect()->to(route('campaigns.show', $campaign).'#kpi')->with('success', 'Đã xóa KPI.');
    }

    public function updateSpend(Request $request, Campaign $campaign)
    {
        Gate::authorize('campaigns.manage');
        $request->merge(['ad_spend' => preg_replace('/\D/', '', (string) $request->input('ad_spend')) ?: null]);
        $data = $request->validate(['ad_spend' => 'nullable|integer|min:0|max:100000000000000'], [], ['ad_spend' => 'chi phí quảng cáo']);
        $old = $campaign->ad_spend;
        $campaign->update($data);
        AuditLogger::log('campaign.ad_spend_updated', $campaign, ['before' => $old, 'after' => $campaign->ad_spend]);

        return redirect()->to(route('campaigns.show', $campaign).'#kpi')->with('success', 'Đã cập nhật chi phí quảng cáo.');
    }

    private function kpiData(Request $request, bool $creating): array
    {
        foreach (['target', 'manual_actual'] as $f) {
            if ($request->filled($f)) {
                // "1.500.000" → 1500000 ; "12,5" → 12.5
                $v = str_replace(' ', '', (string) $request->input($f));
                $v = preg_match('/^\d{1,3}(\.\d{3})+$/', $v) ? str_replace('.', '', $v) : str_replace(',', '.', $v);
                $request->merge([$f => $v]);
            }
        }
        $rules = [
            'target' => 'required|numeric|min:0.01|max:1000000000000000',
            'manual_actual' => 'nullable|numeric|min:0|max:1000000000000000',
            'label' => 'nullable|string|max:120|required_if:metric,custom',
        ];
        if ($creating) {
            $rules['metric'] = ['required', Rule::in(array_keys(CampaignKpi::METRICS))];
        }
        $data = $request->validate($rules, [], ['target' => 'mục tiêu', 'manual_actual' => 'số thực tế', 'label' => 'tên chỉ số', 'metric' => 'chỉ số']);
        $metric = $creating ? $data['metric'] : $request->route('kpi')->metric;
        if (CampaignKpi::METRICS[$metric]['auto']) {
            $data['manual_actual'] = null; // chỉ số tự động lấy từ bài đăng
        }

        return $data;
    }
}
