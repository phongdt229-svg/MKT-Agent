<?php

namespace App\Http\Controllers\Web;

use App\Models\Agent;
use App\Support\AiBudget;
use App\Support\CostEstimator;
use App\Http\Controllers\Controller;
use App\Support\UsageReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Báo cáo token & chi phí AI. */
class ReportController extends Controller
{
    public const PRESETS = [
        '7d' => '7 ngày',
        '30d' => '30 ngày',
        'month' => 'Tháng này',
        'last_month' => 'Tháng trước',
        '90d' => '90 ngày',
        'year' => 'Năm nay',
        '12m' => '12 tháng',
        'last_year' => 'Năm trước',
    ];

    public function usage(Request $request)
    {
        Gate::authorize('reports.view');
        [$from, $to, $preset] = $this->range($request);

        return view('reports.usage', [
            'report' => UsageReport::range($from, $to, $this->group($request, $from, $to)),
            'preset' => $preset,
            'rate' => (float) config('ai.usd_vnd_rate'),
            'budget' => AiBudget::status($request->user()->organization_id),
            'org' => $request->user()->organization,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('reports.view');
        [$from, $to] = $this->range($request);
        $runs = UsageReport::runs($from, $to);
        $clips = UsageReport::videoUsages($from, $to);

        return response()->streamDownload(function () use ($runs, $clips) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM để Excel đọc đúng tiếng Việt
            fputcsv($out, ['Thời gian', 'Mã run', 'Loại', 'Trạng thái', 'Agent', 'Provider', 'Model', 'Người yêu cầu', 'Chiến dịch', 'Đối tượng', 'Token vào', 'Token ra', 'Chi phí (USD)', 'Thời gian chạy (giây)', 'Giây video', 'Hạng mục']);
            $rows = [];
            foreach ($runs as $r) {
                $rows[] = [
                    $r->created_at->format('Y-m-d H:i:s'), $r->uuid, $r->typeLabel(), $r->statusLabel(),
                    $r->agent?->name, $r->provider?->name, $r->model, $r->requester?->name, $r->campaign?->name,
                    $r->plan?->title ?? $r->videoProject?->title,
                    $r->input_tokens, $r->output_tokens, $r->estimated_cost, $r->durationSeconds(), '',
                    UsageReport::CATEGORIES[UsageReport::categoryOf($r)][0],
                ];
            }
            foreach ($clips as $c) {
                $rows[] = [
                    $c->created_at->format('Y-m-d H:i:s'), '', 'Làm phim AI (cảnh '.$c->scene.')', 'Đã tạo',
                    '', $c->provider, $c->model.' '.$c->resolution, $c->requester?->name, $c->campaign?->name,
                    $c->videoProject?->title, '', '', $c->cost_usd, '', $c->seconds,
                    UsageReport::CATEGORIES['video'][0],
                ];
            }
            usort($rows, fn ($a, $b) => strcmp($a[0], $b[0]));
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'bao-cao-token-chi-phi-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Xem theo ngày / tháng / năm. Mặc định tự chọn theo độ dài khoảng thời gian. */
    /** Ước tính chi phí trước khi sản xuất: số video × (token viết kịch bản + tiền làm phim). Chỉ tính, không gọi AI. */
    public function estimate(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('reports.view') || $user->hasPermission('studio.produce'), 403);

        $models = CostEstimator::models();
        $resolutions = array_keys(config('studio.video.gemini.usd_per_second'));
        $scriptModel = Agent::where('code', config('studio.script_agent_code'))->with('provider')->first()?->effectiveModel();
        $defaults = [
            'videos' => 10, 'seconds' => 120,
            'resolution' => config('studio.video.gemini.resolution'),
            'model' => in_array($scriptModel, $models, true) ? $scriptModel : 'gemini-3.5-flash-lite',
            'script_runs' => 1, 'render_runs' => 1,
        ];
        $input = $request->validate([
            'videos' => 'nullable|integer|min:1|max:1000',
            'seconds' => 'nullable|integer|min:3|max:600',
            'resolution' => ['nullable', \Illuminate\Validation\Rule::in($resolutions)],
            'model' => ['nullable', \Illuminate\Validation\Rule::in($models)],
            'script_runs' => 'nullable|integer|min:1|max:10',
            'render_runs' => 'nullable|integer|min:1|max:5',
        ]);
        $input = array_merge($defaults, array_filter($input, fn ($v) => $v !== null));

        $calibration = CostEstimator::calibration($user->organization_id, $input['model']);

        return view('reports.estimate', [
            'input' => $input,
            'result' => CostEstimator::estimate($input, $calibration),
            'actualRates' => CostEstimator::actualVideoRate($user->organization_id),
            'models' => $models,
            'resolutions' => $resolutions,
            'rate' => (float) config('ai.usd_vnd_rate'),
            'budget' => AiBudget::status($user->organization_id),
            'driver' => config('studio.video.driver'),
        ]);
    }

    protected function group(Request $request, CarbonImmutable $from, CarbonImmutable $to): string
    {
        $days = $from->diffInDays($to) + 1;
        $group = $request->query('group');
        if (! array_key_exists((string) $group, UsageReport::GROUPS)) {
            $group = $days <= 62 ? 'day' : ($days <= 731 ? 'month' : 'year');
        }

        return $group === 'day' && $days > 92 ? 'month' : $group; // quá nhiều cột ngày → gộp theo tháng
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} */
    protected function range(Request $request): array
    {
        $today = CarbonImmutable::today();
        $preset = $request->query('preset', '30d');

        if ($request->filled('from') && $request->filled('to')) {
            try {
                $from = CarbonImmutable::createFromFormat('Y-m-d', $request->query('from'))->startOfDay();
                $to = CarbonImmutable::createFromFormat('Y-m-d', $request->query('to'))->startOfDay();
                if ($from->lte($to) && $from->diffInDays($to) <= 1830) { // tối đa ~5 năm
                    return [$from, $to, 'custom'];
                }
            } catch (\Throwable) {
                // bỏ qua, dùng mặc định
            }
        }

        return match ($preset) {
            '7d' => [$today->subDays(6), $today, $preset],
            'month' => [$today->startOfMonth(), $today, $preset],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay(), $preset],
            '90d' => [$today->subDays(89), $today, $preset],
            'year' => [$today->startOfYear(), $today, $preset],
            '12m' => [$today->subMonthsNoOverflow(11)->startOfMonth(), $today, $preset],
            'last_year' => [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()->startOfDay(), $preset],
            default => [$today->subDays(29), $today, '30d'],
        };
    }
}
