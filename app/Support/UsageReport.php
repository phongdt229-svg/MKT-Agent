<?php

namespace App\Support;

use App\Models\AiRun;
use App\Models\VideoUsage;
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

    public const GROUPS = ['day' => 'Ngày', 'month' => 'Tháng', 'year' => 'Năm'];

    /** Hạng mục chi phí: [tên, biểu tượng, loại AI Run thuộc hạng mục]. "video" = làm phim AI (tính theo giây). */
    public const CATEGORIES = [
        'plan' => ['Lập kế hoạch', '🧭', ['plan_generation', 'plan_revision']],
        'script' => ['Viết kịch bản video', '📝', ['video_script', 'video_script_revision']],
        'task' => ['Agent làm nhiệm vụ', '🤖', ['task_execution', 'task_revision']],
        'video' => ['Làm phim AI', '🎬', []],
        'other' => ['Khác', '•', []],
    ];

    public static function categoryOf(AiRun $run): string
    {
        foreach (self::CATEGORIES as $key => [, , $types]) {
            if (in_array($run->type, $types, true)) {
                return $key;
            }
        }

        return 'other';
    }

    /**
     * Báo cáo chi tiết cho trang web: tổng quan, chuỗi theo kỳ (ngày/tháng/năm) và các nhóm.
     * Chi phí gồm 2 phần: AI viết (token) và làm phim AI (tính theo giây video).
     */
    public static function range(CarbonImmutable $from, CarbonImmutable $to, string $group = 'day'): array
    {
        $group = array_key_exists($group, self::GROUPS) ? $group : 'day';
        $runs = self::runs($from, $to);
        $clips = self::videoUsages($from, $to);

        $series = [];
        $start = match ($group) { 'year' => $from->startOfYear(), 'month' => $from->startOfMonth(), default => $from->startOfDay() };
        foreach (CarbonPeriod::create($start, '1 '.$group, $to->startOfDay()) as $t) {
            $key = self::bucket($t, $group);
            $series[$key] = [
                'key' => $key, 'label' => self::bucketLabel($t, $group, false), 'title' => self::bucketLabel($t, $group, true),
                'runs' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'ai_cost' => 0.0,
                'video_clips' => 0, 'video_seconds' => 0, 'video_cost' => 0.0, 'cost' => 0.0,
                'cat' => array_fill_keys(array_keys(self::CATEGORIES), 0.0),
            ];
        }
        foreach ($runs as $r) {
            $k = self::bucket($r->created_at, $group);
            if (isset($series[$k])) {
                $series[$k]['runs']++;
                $series[$k]['input_tokens'] += (int) $r->input_tokens;
                $series[$k]['output_tokens'] += (int) $r->output_tokens;
                $series[$k]['ai_cost'] += (float) $r->estimated_cost;
                $series[$k]['cat'][self::categoryOf($r)] += (float) $r->estimated_cost;
            }
        }
        foreach ($clips as $c) {
            $k = self::bucket($c->created_at, $group);
            if (isset($series[$k])) {
                $series[$k]['video_clips']++;
                $series[$k]['video_seconds'] += $c->seconds;
                $series[$k]['video_cost'] += $c->cost_usd;
                $series[$k]['cat']['video'] += $c->cost_usd;
            }
        }
        foreach ($series as &$row) {
            $row['ai_cost'] = round($row['ai_cost'], 4);
            $row['video_cost'] = round($row['video_cost'], 4);
            $row['cost'] = round($row['ai_cost'] + $row['video_cost'], 4);
            $row['cat'] = array_map(fn ($v) => round($v, 4), $row['cat']);
        }
        unset($row);

        $monthSpent = (float) AiRun::where('created_at', '>=', now()->startOfMonth())->sum('estimated_cost');
        $summary = self::summary($runs);
        $video = [
            'cost' => round((float) $clips->sum('cost_usd'), 4),
            'seconds' => (int) $clips->sum('seconds'),
            'clips' => $clips->count(),
            'videos' => $clips->pluck('video_project_id')->filter()->unique()->count(),
        ];

        return [
            'from' => $from, 'to' => $to, 'group' => $group,
            'summary' => $summary,
            'video' => $video,
            'total_cost' => round($summary['cost'] + $video['cost'], 4),
            'series' => array_values($series),
            'categories' => self::categories($runs, $clips),
            'video_full_cost' => self::videoFullCost($runs, $clips),
            'video_by_project' => $clips->groupBy(fn (VideoUsage $c) => $c->video_project_id ?? 0)->map(fn (Collection $g) => [
                'name' => $g->first()->videoProject?->title ?? '(video đã xóa)',
                'project' => $g->first()->videoProject,
                'clips' => $g->count(), 'seconds' => (int) $g->sum('seconds'),
                'cost' => round((float) $g->sum('cost_usd'), 4), 'last_at' => $g->max('created_at'),
            ])->sortByDesc('cost')->values(),
            'video_by_model' => $clips->groupBy(fn (VideoUsage $c) => $c->model.' · '.($c->resolution ?? '—'))->map(fn (Collection $g, $name) => [
                'name' => (string) $name, 'clips' => $g->count(), 'seconds' => (int) $g->sum('seconds'),
                'cost' => round((float) $g->sum('cost_usd'), 4),
            ])->sortByDesc('cost')->values(),
            'by_model' => self::groupBy($runs, fn (AiRun $r) => $r->model ?? '—'),
            'by_agent' => self::groupBy($runs, fn (AiRun $r) => $r->agent?->name ?? '(đã xóa)'),
            'by_user' => self::groupBy($runs, fn (AiRun $r) => $r->requester?->name ?? '—'),
            'by_type' => self::groupBy($runs, fn (AiRun $r) => $r->typeLabel()),
            'by_campaign' => self::groupBy($runs, fn (AiRun $r) => $r->campaign?->name ?? 'Không gắn chiến dịch'),
            'performance' => [
                'by_provider' => self::performance($runs, fn (AiRun $r) => implode(' · ', array_filter([$r->provider?->name, $r->model ?? '—']))),
                'by_agent' => self::performance($runs, fn (AiRun $r) => $r->agent?->name ?? 'AI Manager / khác'),
            ],
            'top_runs' => $runs->where('estimated_cost', '>', 0)->sortByDesc('estimated_cost')->take(10)->values(),
            'budget' => [
                'limit' => (float) config('ai.monthly_budget_usd'),
                'spent' => round($monthSpent, 4),
                'percent' => config('ai.monthly_budget_usd') > 0 ? round($monthSpent / config('ai.monthly_budget_usd') * 100, 1) : null,
                'video_spent' => round((float) VideoUsage::where('created_at', '>=', now()->startOfMonth())->sum('cost_usd'), 4),
            ],
        ];
    }

    /** Tổng hợp theo hạng mục; "wasted" = chi phí của các lần lỗi/hủy (AI đã trả lời nên vẫn bị tính phí). */
    private static function categories(Collection $runs, Collection $clips): array
    {
        $out = [];
        foreach (self::CATEGORIES as $key => [$name, $icon]) {
            $out[$key] = ['key' => $key, 'name' => $name, 'icon' => $icon, 'count' => 0, 'failed' => 0,
                'input_tokens' => 0, 'output_tokens' => 0, 'seconds' => 0, 'cost' => 0.0, 'wasted' => 0.0];
        }
        foreach ($runs as $r) {
            $c = &$out[self::categoryOf($r)];
            $c['count']++;
            $c['input_tokens'] += (int) $r->input_tokens;
            $c['output_tokens'] += (int) $r->output_tokens;
            $c['cost'] += (float) $r->estimated_cost;
            if (in_array($r->status, ['failed', 'timeout', 'cancelled'], true)) {
                $c['failed']++;
                $c['wasted'] += (float) $r->estimated_cost;
            }
            unset($c);
        }
        $out['video']['count'] = $clips->count();
        $out['video']['seconds'] = (int) $clips->sum('seconds');
        $out['video']['cost'] = (float) $clips->sum('cost_usd');

        return collect($out)
            ->map(fn ($c) => ['cost' => round($c['cost'], 4), 'wasted' => round($c['wasted'], 4)] + $c)
            ->reject(fn ($c) => $c['key'] === 'other' && $c['count'] === 0)
            ->all();
    }

    /** Chi phí trọn gói mỗi video = token viết kịch bản + tiền làm phim. */
    private static function videoFullCost(Collection $runs, Collection $clips): Collection
    {
        $rows = [];
        foreach ($runs->whereNotNull('video_project_id') as $r) {
            $row = &$rows[$r->video_project_id];
            $row ??= ['project' => $r->videoProject, 'script_runs' => 0, 'script_tokens' => 0, 'script_cost' => 0.0, 'clips' => 0, 'seconds' => 0, 'video_cost' => 0.0];
            $row['script_runs']++;
            $row['script_tokens'] += (int) $r->input_tokens + (int) $r->output_tokens;
            $row['script_cost'] += (float) $r->estimated_cost;
            unset($row);
        }
        foreach ($clips->whereNotNull('video_project_id') as $c) {
            $row = &$rows[$c->video_project_id];
            $row ??= ['project' => $c->videoProject, 'script_runs' => 0, 'script_tokens' => 0, 'script_cost' => 0.0, 'clips' => 0, 'seconds' => 0, 'video_cost' => 0.0];
            $row['clips']++;
            $row['seconds'] += $c->seconds;
            $row['video_cost'] += $c->cost_usd;
            unset($row);
        }

        return collect($rows)->map(fn ($r) => array_merge($r, [
            'name' => $r['project']?->title ?? '(video đã xóa)',
            'script_cost' => round($r['script_cost'], 4),
            'video_cost' => round($r['video_cost'], 4),
            'total' => round($r['script_cost'] + $r['video_cost'], 4),
        ]))->sortByDesc('total')->values();
    }

    /** @return Collection<int, VideoUsage> */
    public static function videoUsages(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return VideoUsage::with('videoProject:id,title', 'requester:id,name', 'campaign:id,name')
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->orderBy('created_at')->get();
    }

    private static function bucket(\DateTimeInterface $t, string $group): string
    {
        return $t->format(match ($group) { 'year' => 'Y', 'month' => 'Y-m', default => 'Y-m-d' });
    }

    private static function bucketLabel(\DateTimeInterface $t, string $group, bool $long): string
    {
        return match ($group) {
            'year' => ($long ? 'Năm ' : '').$t->format('Y'),
            'month' => ($long ? 'Tháng ' : '').$t->format('m/Y'),
            default => $t->format($long ? 'd/m/Y' : 'd/m'),
        };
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

    /**
     * Hiệu năng (PLAN §7.4): tỷ lệ thành công và thời gian phản hồi theo nhóm.
     * Thời gian chỉ tính lần chạy đã có giờ bắt đầu và kết thúc; p95 = 95% số lần chạy xong trong khoảng này.
     *
     * @return Collection<int, array> chậm nhất lên đầu
     */
    public static function performance(Collection $runs, callable $key): Collection
    {
        return $runs->groupBy($key)->map(function (Collection $g, $name) {
            $finished = $g->whereIn('status', ['succeeded', 'failed', 'timeout']);
            $succeeded = $g->where('status', 'succeeded')->count();
            $durations = $g->map(fn (AiRun $r) => $r->durationSeconds())->filter(fn ($d) => $d !== null)->sort()->values();

            return [
                'name' => (string) $name,
                'runs' => $g->count(),
                'succeeded' => $succeeded,
                'failed' => $g->whereIn('status', ['failed', 'timeout'])->count(),
                'success_rate' => $finished->count() ? round($succeeded / $finished->count() * 100, 1) : null,
                'avg_seconds' => $durations->count() ? round($durations->avg(), 1) : null,
                'p95_seconds' => $durations->count() ? $durations[(int) ceil(0.95 * $durations->count()) - 1] : null,
                'max_seconds' => $durations->max(),
            ];
        })->sortByDesc(fn ($r) => $r['avg_seconds'] ?? -1)->values();
    }
}
