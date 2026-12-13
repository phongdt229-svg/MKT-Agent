<?php

namespace App\Http\Controllers\Web;

use App\Support\AiBudget;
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
    private function group(Request $request, CarbonImmutable $from, CarbonImmutable $to): string
    {
        $days = $from->diffInDays($to) + 1;
        $group = $request->query('group');
        if (! array_key_exists((string) $group, UsageReport::GROUPS)) {
            $group = $days <= 62 ? 'day' : ($days <= 731 ? 'month' : 'year');
        }

        return $group === 'day' && $days > 92 ? 'month' : $group; // quá nhiều cột ngày → gộp theo tháng
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} */
    private function range(Request $request): array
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
