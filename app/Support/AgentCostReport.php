<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\AiRun;
use App\Models\VideoUsage;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Chi phí theo từng Agent, gộp theo ngày / tháng / năm.
 * - AI viết: chi phí ước tính của AI Run (theo token) của Agent đó.
 * - Làm phim AI: chi phí cảnh phim (VideoUsage) tính cho Agent "Đạo diễn phim AI".
 * AI Run không gắn Agent được gom vào "Không gắn Agent".
 */
class AgentCostReport
{
    /** Số Agent tốn nhất hiển thị riêng trên biểu đồ / bảng ma trận; còn lại gộp "Khác". */
    public const TOP = 6;

    public const NO_AGENT = 0;

    public static function build(CarbonImmutable $from, CarbonImmutable $to, string $group, ?int $agentId = null): array
    {
        $runs = AiRun::with('agent:id,name,code')
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($agentId !== null, fn ($q) => $agentId === self::NO_AGENT ? $q->whereNull('agent_id') : $q->where('agent_id', $agentId))
            ->get(['id', 'agent_id', 'type', 'status', 'input_tokens', 'output_tokens', 'estimated_cost', 'created_at']);

        $videoAgent = Agent::where('code', config('studio.video_agent_code'))->first(['id', 'name', 'code']);
        $clips = ($agentId === null || ($videoAgent && $agentId === $videoAgent->id))
            ? VideoUsage::whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->get(['seconds', 'cost_usd', 'created_at'])
            : collect();
        $videoAgentId = $videoAgent?->id ?? -1;

        $buckets = self::buckets($from, $to, $group);
        $agents = [];
        $add = function (int $id, string $name, ?string $code) use (&$agents, $buckets) {
            $agents[$id] ??= [
                'id' => $id, 'name' => $name, 'code' => $code,
                'runs' => 0, 'succeeded' => 0, 'failed' => 0, 'input_tokens' => 0, 'output_tokens' => 0,
                'ai_cost' => 0.0, 'video_cost' => 0.0, 'clips' => 0, 'video_seconds' => 0, 'cost' => 0.0,
                'series' => array_fill_keys(array_keys($buckets), 0.0),
                'rows' => array_fill_keys(array_keys($buckets), ['runs' => 0, 'succeeded' => 0, 'failed' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'ai_cost' => 0.0, 'video_cost' => 0.0, 'clips' => 0]),
            ];
        };

        foreach ($runs as $r) {
            $id = $r->agent_id ?? self::NO_AGENT;
            $add($id, $r->agent?->name ?? ($r->agent_id ? '(Agent đã xóa)' : 'Không gắn Agent'), $r->agent?->code);
            $k = UsageReport::bucket($r->created_at, $group);
            $cost = (float) $r->estimated_cost;
            $ok = $r->status === 'succeeded';
            $bad = in_array($r->status, ['failed', 'timeout'], true);
            $a = &$agents[$id];
            $a['runs']++;
            $a['succeeded'] += (int) $ok;
            $a['failed'] += (int) $bad;
            $a['input_tokens'] += (int) $r->input_tokens;
            $a['output_tokens'] += (int) $r->output_tokens;
            $a['ai_cost'] += $cost;
            if (isset($a['rows'][$k])) {
                $row = &$a['rows'][$k];
                $row['runs']++;
                $row['succeeded'] += (int) $ok;
                $row['failed'] += (int) $bad;
                $row['input_tokens'] += (int) $r->input_tokens;
                $row['output_tokens'] += (int) $r->output_tokens;
                $row['ai_cost'] += $cost;
                $a['series'][$k] += $cost;
                unset($row);
            }
            unset($a);
        }
        if ($clips->isNotEmpty()) {
            $add($videoAgentId, $videoAgent?->name ?? 'Làm phim AI', $videoAgent?->code);
            $a = &$agents[$videoAgentId];
            foreach ($clips as $c) {
                $k = UsageReport::bucket($c->created_at, $group);
                $a['video_cost'] += (float) $c->cost_usd;
                $a['clips']++;
                $a['video_seconds'] += (int) $c->seconds;
                if (isset($a['rows'][$k])) {
                    $a['rows'][$k]['video_cost'] += (float) $c->cost_usd;
                    $a['rows'][$k]['clips']++;
                    $a['series'][$k] += (float) $c->cost_usd;
                }
            }
            unset($a);
        }

        $list = collect($agents)->map(function ($a) use ($buckets) {
            $a['cost'] = round($a['ai_cost'] + $a['video_cost'], 6);
            $a['ai_cost'] = round($a['ai_cost'], 6);
            $a['video_cost'] = round($a['video_cost'], 6);
            $a['series'] = array_map(fn ($v) => round($v, 6), $a['series']);
            $a['avg_per_bucket'] = count($buckets) ? round($a['cost'] / count($buckets), 6) : 0.0;
            $a['active_buckets'] = count(array_filter($a['series'], fn ($v) => $v > 0));

            return $a;
        })->sortByDesc('cost')->values();

        $total = round($list->sum('cost'), 6);
        $top = $list->filter(fn ($a) => $a['cost'] > 0)->take(self::TOP)->values();
        $topIds = $top->pluck('id')->all();
        $rest = $list->reject(fn ($a) => in_array($a['id'], $topIds, true));

        $matrix = [];
        foreach ($buckets as $k => $b) {
            $cells = [];
            foreach ($top as $a) {
                $cells[$a['id']] = $a['series'][$k];
            }
            $other = round($rest->sum(fn ($a) => $a['series'][$k]), 6);
            $matrix[$k] = $b + ['cells' => $cells, 'other' => $other, 'total' => round(array_sum($cells) + $other, 6)];
        }

        return [
            'from' => $from, 'to' => $to, 'group' => $group,
            'agents' => $list,
            'top' => $top,
            'has_other' => $rest->contains(fn ($a) => $a['cost'] > 0),
            'matrix' => $matrix,
            'total' => $total,
            'ai_cost' => round($list->sum('ai_cost'), 6),
            'video_cost' => round($list->sum('video_cost'), 6),
            'tokens' => $list->sum('input_tokens') + $list->sum('output_tokens'),
            'runs' => $list->sum('runs'),
            'bucket_count' => count($buckets),
            'avg_per_bucket' => count($buckets) ? round($total / count($buckets), 6) : 0.0,
            'peak' => collect($matrix)->sortByDesc('total')->first(),
        ];
    }

    /** Các kỳ trong khoảng: [khóa => ['key', 'label', 'title']]. */
    public static function buckets(CarbonImmutable $from, CarbonImmutable $to, string $group): array
    {
        $start = match ($group) { 'year' => $from->startOfYear(), 'month' => $from->startOfMonth(), default => $from->startOfDay() };
        $out = [];
        foreach (CarbonPeriod::create($start, '1 '.$group, $to->startOfDay()) as $t) {
            $k = UsageReport::bucket($t, $group);
            $out[$k] = ['key' => $k, 'label' => UsageReport::bucketLabel($t, $group, false), 'title' => UsageReport::bucketLabel($t, $group, true)];
        }

        return $out;
    }

    /** Agent có thể chọn trong bộ lọc. */
    public static function agentOptions(): Collection
    {
        return Agent::orderBy('name')->get(['id', 'name']);
    }
}
