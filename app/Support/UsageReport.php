<?php

namespace App\Support;

use App\Models\AiRun;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/** Khả năng quan sát (PLAN §7.4): số lần chạy, tỷ lệ thành công, thời gian, token, chi phí. */
class UsageReport
{
    /** API cũ: N ngày gần nhất. */
    public static function build(int $days): array
    {
        $runs = AiRun::where('created_at', '>=', now()->subDays($days))->get();
        $summary = self::summary($runs);

        return [
            'period_days' => $days,
            'total_runs' => $summary['runs'],
            'by_status' => $runs->countBy('status'),
            'success_rate' => $summary['success_rate'],
            'avg_duration_seconds' => $summary['avg_duration_seconds'],
            'input_tokens' => $summary['input_tokens'],
            'output_tokens' => $summary['output_tokens'],
            'estimated_cost_usd' => $summary['cost'],
            'by_model' => self::groupBy($runs, fn (AiRun $r) => $r->model ?? '—')->map(fn ($g) => [
                'runs' => $g['runs'],
                'input_tokens' => $g['input_tokens'],
                'output_tokens' => $g['output_tokens'],
                'estimated_cost_usd' => $g['cost'],
            ]),
        ];
    }

    /** Báo cáo chi tiết cho trang web: tổng quan, theo ngày và các nhóm. */
    public static function range(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $runs = self::runs($from, $to);

        $byDay = [];
        foreach (CarbonPeriod::create($from->startOfDay(), $to->startOfDay()) as $day) {
            $byDay[$day->toDateString()] = ['date' => $day->toDateString(), 'runs' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'cost' => 0.0];
        }
        foreach ($runs as $r) {
            $d = $r->created_at->toDateString();
            if (isset($byDay[$d])) {
                $byDay[$d]['runs']++;
                $byDay[$d]['input_tokens'] += (int) $r->input_tokens;
                $byDay[$d]['output_tokens'] += (int) $r->output_tokens;
                $byDay[$d]['cost'] += (float) $r->estimated_cost;
            }
        }

        $monthSpent = (float) AiRun::where('created_at', '>=', now()->startOfMonth())->sum('estimated_cost');

        return [
            'from' => $from, 'to' => $to,
            'summary' => self::summary($runs),
            'by_day' => array_values($byDay),
            'by_model' => self::groupBy($runs, fn (AiRun $r) => $r->model ?? '—'),
            'by_agent' => self::groupBy($runs, fn (AiRun $r) => $r->agent?->name ?? '(đã xóa)'),
            'by_user' => self::groupBy($runs, fn (AiRun $r) => $r->requester?->name ?? '—'),
            'by_type' => self::groupBy($runs, fn (AiRun $r) => $r->typeLabel()),
            'by_campaign' => self::groupBy($runs, fn (AiRun $r) => $r->campaign?->name ?? 'Không gắn chiến dịch'),
            'top_runs' => $runs->where('estimated_cost', '>', 0)->sortByDesc('estimated_cost')->take(10)->values(),
            'budget' => [
                'limit' => (float) config('ai.monthly_budget_usd'),
                'spent' => round($monthSpent, 4),
                'percent' => config('ai.monthly_budget_usd') > 0 ? round($monthSpent / config('ai.monthly_budget_usd') * 100, 1) : null,
            ],
        ];
    }

    /** @return Collection<int, AiRun> */
    public static function runs(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return AiRun::with('agent:id,name', 'requester:id,name', 'campaign:id,name', 'provider:id,name', 'plan:id,title', 'videoProject:id,title')
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->orderBy('created_at')->get();
    }

    private static function summary(Collection $runs): array
    {
        $finished = $runs->whereIn('status', ['succeeded', 'failed', 'timeout']);
        $durations = $runs->map(fn (AiRun $r) => $r->durationSeconds())->filter();
        $cost = round((float) $runs->sum('estimated_cost'), 4);
        $succeeded = $runs->where('status', 'succeeded')->count();

        return [
            'runs' => $runs->count(),
            'succeeded' => $succeeded,
            'failed' => $runs->whereIn('status', ['failed', 'timeout'])->count(),
            'success_rate' => $finished->count() ? round($succeeded / $finished->count() * 100, 1) : null,
            'avg_duration_seconds' => $durations->count() ? round($durations->avg(), 1) : null,
            'input_tokens' => (int) $runs->sum('input_tokens'),
            'output_tokens' => (int) $runs->sum('output_tokens'),
            'cost' => $cost,
            'avg_cost_per_success' => $succeeded ? round($cost / $succeeded, 4) : null,
        ];
    }

    /** @return Collection<string, array> sắp xếp theo chi phí giảm dần */
    private static function groupBy(Collection $runs, callable $key): Collection
    {
        return $runs->groupBy($key)->map(fn (Collection $g, $name) => [
            'name' => (string) $name,
            'runs' => $g->count(),
            'failed' => $g->whereIn('status', ['failed', 'timeout'])->count(),
            'input_tokens' => (int) $g->sum('input_tokens'),
            'output_tokens' => (int) $g->sum('output_tokens'),
            'cost' => round((float) $g->sum('estimated_cost'), 4),
        ])->sortByDesc('cost');
    }
}
