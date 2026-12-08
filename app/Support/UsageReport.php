<?php

namespace App\Support;

use App\Models\AiRun;

/** Khả năng quan sát (PLAN §7.4): số lần chạy, tỷ lệ thành công, thời gian, token, chi phí. */
class UsageReport
{
    public static function build(int $days): array
    {
        $runs = AiRun::where('created_at', '>=', now()->subDays($days))->get();
        $finished = $runs->whereIn('status', ['succeeded', 'failed', 'timeout']);
        $durations = $runs->map(fn (AiRun $r) => $r->durationSeconds())->filter();

        return [
            'period_days' => $days,
            'total_runs' => $runs->count(),
            'by_status' => $runs->countBy('status'),
            'success_rate' => $finished->count() ? round($runs->where('status', 'succeeded')->count() / $finished->count() * 100, 1) : null,
            'avg_duration_seconds' => $durations->count() ? round($durations->avg(), 1) : null,
            'input_tokens' => (int) $runs->sum('input_tokens'),
            'output_tokens' => (int) $runs->sum('output_tokens'),
            'estimated_cost_usd' => round((float) $runs->sum('estimated_cost'), 4),
            'by_model' => $runs->groupBy('model')->map(fn ($g) => [
                'runs' => $g->count(),
                'input_tokens' => (int) $g->sum('input_tokens'),
                'output_tokens' => (int) $g->sum('output_tokens'),
                'estimated_cost_usd' => round((float) $g->sum('estimated_cost'), 4),
            ]),
        ];
    }
}
