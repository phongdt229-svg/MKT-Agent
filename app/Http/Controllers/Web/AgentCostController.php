<?php

namespace App\Http\Controllers\Web;

use App\Models\Agent;
use App\Support\AgentCostReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Chi phí theo từng Agent theo ngày / tháng / năm (dùng chung bộ lọc thời gian với báo cáo Token & chi phí). */
class AgentCostController extends ReportController
{
    public function index(Request $request)
    {
        Gate::authorize('reports.view');
        [$from, $to, $preset] = $this->range($request);
        $group = $this->group($request, $from, $to);
        $agentId = $this->agentId($request);

        return view('reports.agent_costs', [
            'report' => AgentCostReport::build($from, $to, $group, $agentId),
            'preset' => $preset,
            'agentId' => $agentId,
            'agent' => $agentId ? Agent::find($agentId) : null,
            'agentOptions' => AgentCostReport::agentOptions(),
            'rate' => (float) config('ai.usd_vnd_rate'),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('reports.view');
        [$from, $to] = $this->range($request);
        $group = $this->group($request, $from, $to);
        $report = AgentCostReport::build($from, $to, $group, $this->agentId($request));
        $buckets = AgentCostReport::buckets($from, $to, $group);
        $rate = (float) config('ai.usd_vnd_rate');

        return response()->streamDownload(function () use ($report, $buckets, $rate) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM để Excel đọc đúng tiếng Việt
            fputcsv($out, ['Kỳ', 'Agent', 'Mã Agent', 'Lần chạy', 'Thành công', 'Lỗi', 'Token vào', 'Token ra', 'Chi phí AI viết (USD)', 'Cảnh phim', 'Chi phí làm phim (USD)', 'Tổng (USD)', 'Tổng (VND)']);
            foreach ($buckets as $k => $b) {
                foreach ($report['agents'] as $a) {
                    $r = $a['rows'][$k];
                    $cost = round($r['ai_cost'] + $r['video_cost'], 6);
                    if ($r['runs'] === 0 && $r['clips'] === 0) {
                        continue;
                    }
                    fputcsv($out, [$b['title'], $a['name'], $a['code'], $r['runs'], $r['succeeded'], $r['failed'], $r['input_tokens'], $r['output_tokens'],
                        round($r['ai_cost'], 6), $r['clips'], round($r['video_cost'], 6), $cost, round($cost * $rate)]);
                }
            }
            fclose($out);
        }, 'chi-phi-theo-agent-'.$group.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** null = mọi Agent; 0 = AI Run không gắn Agent; id khác phải thuộc tổ chức (global scope). */
    private function agentId(Request $request): ?int
    {
        $raw = $request->query('agent');
        if ($raw === null || $raw === '' || ! ctype_digit((string) $raw)) {
            return null;
        }
        $id = (int) $raw;

        return $id === AgentCostReport::NO_AGENT || Agent::whereKey($id)->exists() ? $id : null;
    }
}
