<?php

namespace App\Http\Controllers\Web;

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
    ];

    public function usage(Request $request)
    {
        Gate::authorize('reports.view');
        [$from, $to, $preset] = $this->range($request);

        return view('reports.usage', [
            'report' => UsageReport::range($from, $to),
            'preset' => $preset,
            'rate' => (float) config('ai.usd_vnd_rate'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('reports.view');
        [$from, $to] = $this->range($request);
        $runs = UsageReport::runs($from, $to);

        return response()->streamDownload(function () use ($runs) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM để Excel đọc đúng tiếng Việt
            fputcsv($out, ['Thời gian', 'Mã run', 'Loại', 'Trạng thái', 'Agent', 'Provider', 'Model', 'Người yêu cầu', 'Chiến dịch', 'Đối tượng', 'Token vào', 'Token ra', 'Chi phí (USD)', 'Thời gian chạy (giây)']);
            foreach ($runs as $r) {
                fputcsv($out, [
                    $r->created_at->format('Y-m-d H:i:s'), $r->uuid, $r->typeLabel(), $r->statusLabel(),
                    $r->agent?->name, $r->provider?->name, $r->model, $r->requester?->name, $r->campaign?->name,
                    $r->plan?->title ?? $r->videoProject?->title,
                    $r->input_tokens, $r->output_tokens, $r->estimated_cost, $r->durationSeconds(),
                ]);
            }
            fclose($out);
        }, 'bao-cao-token-chi-phi-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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
                if ($from->lte($to) && $from->diffInDays($to) <= 366) {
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
            default => [$today->subDays(29), $today, '30d'],
        };
    }
}
