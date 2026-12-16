<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\AiRun;
use App\Models\SocialPost;
use App\Models\Task;
use App\Models\VideoProject;
use App\Models\VideoUsage;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Hiệu suất làm việc của từng Agent trong một khoảng thời gian, tính từ dữ liệu thật:
 * AI Run (số lần, thành công, làm lại, thời gian, token, chi phí), nhiệm vụ được giao
 * và sản phẩm của phòng sản xuất (cảnh phim đã dựng, bài đã đăng).
 */
class AgentPerformance
{
    public const PERIODS = ['today' => 'Hôm nay', '7d' => '7 ngày', '30d' => '30 ngày', '90d' => '90 ngày'];

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function period(string $key): array
    {
        $to = CarbonImmutable::now();

        return [match ($key) {
            'today' => $to->startOfDay(),
            '30d' => $to->subDays(29)->startOfDay(),
            '90d' => $to->subDays(89)->startOfDay(),
            default => $to->subDays(6)->startOfDay(),
        }, $to];
    }

    /** Số liệu cho mọi Agent: [agent_id => stats]. */
    public static function forAgents(Collection $agents, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $runs = AiRun::whereBetween('created_at', [$from, $to])->whereNotNull('agent_id')->get()->groupBy('agent_id');
        $tasks = Task::where('assignee_type', 'agent')->whereIn('assignee_id', $agents->pluck('id'))->get()->groupBy('assignee_id');
        $studio = self::studioOutput($from, $to);
        $days = self::days($from, $to);

        return $agents->mapWithKeys(fn (Agent $a) => [
            $a->id => self::stats($a, $runs->get($a->id, collect()), $tasks->get($a->id, collect()), $studio, $days, $from, $to),
        ]);
    }

    /** Số liệu một Agent, kèm phân tích chi tiết cho trang hiệu suất riêng. */
    public static function detail(Agent $agent, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $runs = AiRun::where('agent_id', $agent->id)->whereBetween('created_at', [$from, $to])
            ->with('task:id,title', 'videoProject:id,title', 'plan:id,title', 'requester:id,name')->orderByDesc('id')->get();
        $tasks = Task::where('assignee_type', 'agent')->where('assignee_id', $agent->id)->with('campaign:id,name')->get();
        $days = self::days($from, $to);
        $stats = self::stats($agent, $runs, $tasks, self::studioOutput($from, $to), $days, $from, $to);

        $finished = fn (Collection $g) => $g->whereIn('status', ['succeeded', 'failed', 'timeout']);

        return $stats + [
            'by_type' => $runs->groupBy('type')->map(fn (Collection $g, $type) => [
                'name' => AiRun::TYPES[$type] ?? $type,
                'runs' => $g->count(),
                'success_rate' => $finished($g)->count() ? round($g->where('status', 'succeeded')->count() / $finished($g)->count() * 100, 1) : null,
                'avg_seconds' => self::avg($g),
                'tokens' => (int) $g->sum('input_tokens') + (int) $g->sum('output_tokens'),
                'cost' => round((float) $g->sum('estimated_cost'), 4),
            ])->sortByDesc('runs')->values(),
            'errors' => $runs->whereIn('status', ['failed', 'timeout'])->groupBy(fn (AiRun $r) => $r->error_code ?: $r->status)
                ->map(fn (Collection $g, $code) => ['code' => (string) $code, 'count' => $g->count(), 'last' => $g->first()])
                ->sortByDesc('count')->values(),
            'by_model' => $runs->groupBy(fn (AiRun $r) => $r->model ?? '—')->map(fn (Collection $g, $m) => [
                'name' => (string) $m, 'runs' => $g->count(), 'avg_seconds' => self::avg($g), 'cost' => round((float) $g->sum('estimated_cost'), 4),
            ])->sortByDesc('runs')->values(),
            'recent_runs' => $runs->take(15),
            'open_tasks' => $tasks->whereIn('status', ['todo', 'in_progress', 'review', 'blocked'])->sortBy('due_at')->values(),
        ];
    }

    /** Tổng hợp cả đội từ số liệu từng Agent. */
    public static function totals(Collection $stats): array
    {
        $finished = $stats->sum('finished');
        $durations = $stats->sum('duration_count');

        return [
            'runs' => $stats->sum('runs'),
            'succeeded' => $stats->sum('succeeded'),
            'failed' => $stats->sum('failed'),
            'success_rate' => $finished ? round($stats->sum('succeeded') / $finished * 100, 1) : null,
            'avg_seconds' => $durations ? round($stats->sum('duration_total') / $durations, 1) : null,
            'tokens' => $stats->sum('tokens'),
            'cost' => round($stats->sum('cost'), 4),
            'tasks_done' => $stats->sum('tasks_done'),
            'tasks_open' => $stats->sum('tasks_open'),
            'deliverables_accepted' => $stats->sum('accepted'),
            'outputs' => $stats->sum('outputs'),
            'series' => collect($stats->first()['series'] ?? [])->keys()
                ->mapWithKeys(fn ($d) => [$d => $stats->sum(fn ($s) => $s['series'][$d] ?? 0)])->all(),
        ];
    }

    private static function stats(Agent $a, Collection $runs, Collection $tasks, array $studio, array $days, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $finished = $runs->whereIn('status', ['succeeded', 'failed', 'timeout']);
        $succeeded = $runs->where('status', 'succeeded')->count();
        $durations = $runs->map(fn (AiRun $r) => $r->durationSeconds())->filter(fn ($d) => $d !== null)->sort()->values();
        $cost = round((float) $runs->sum('estimated_cost'), 4);
        $revisions = $runs->filter(fn (AiRun $r) => str_ends_with($r->type, '_revision'))->count();

        $series = array_fill_keys($days, 0);
        foreach ($runs as $r) {
            $d = $r->created_at->format('Y-m-d');
            if (isset($series[$d])) {
                $series[$d]++;
            }
        }

        $done = $tasks->where('status', 'done')->filter(fn (Task $t) => $t->updated_at && $t->updated_at->between($from, $to));
        $withDeliverable = $tasks->whereNotNull('execution_status')->whereIn('execution_status', ['accepted', 'awaiting_review', 'failed']);
        $accepted = $tasks->where('execution_status', 'accepted')->count();

        // Sản phẩm đầu ra: kết quả AI thành công, cộng sản phẩm của phòng sản xuất
        $extra = match ($a->code) {
            config('studio.video_agent_code') => ['label' => 'cảnh phim', 'count' => $studio['clips'], 'seconds' => $studio['seconds'], 'cost' => $studio['video_cost']],
            config('studio.publisher_agent_code') => ['label' => 'bài đã đăng', 'count' => $studio['published'], 'seconds' => 0, 'cost' => 0.0],
            default => null,
        };
        foreach ($extra ? $studio['series_'.($a->code === config('studio.video_agent_code') ? 'clips' : 'published')] : [] as $d => $n) {
            if (isset($series[$d])) {
                $series[$d] += $n;
            }
        }

        $lastRun = $runs->max('created_at');
        $lastActive = collect([$lastRun, $extra ? $studio['last_'.($a->code === config('studio.video_agent_code') ? 'clip' : 'published')] : null])->filter()->max();

        return [
            'runs' => $runs->count(),
            'finished' => $finished->count(),
            'succeeded' => $succeeded,
            'failed' => $runs->whereIn('status', ['failed', 'timeout'])->count(),
            'success_rate' => $finished->count() ? round($succeeded / $finished->count() * 100, 1) : null,
            'revisions' => $revisions,
            'revision_rate' => $runs->count() ? round($revisions / $runs->count() * 100, 1) : null,
            'avg_seconds' => $durations->count() ? round($durations->avg(), 1) : null,
            'p95_seconds' => $durations->count() ? $durations[(int) ceil(0.95 * $durations->count()) - 1] : null,
            'duration_total' => (float) $durations->sum(),
            'duration_count' => $durations->count(),
            'tokens' => (int) $runs->sum('input_tokens') + (int) $runs->sum('output_tokens'),
            'cost' => round($cost + ($extra['cost'] ?? 0), 4),
            'cost_per_success' => $succeeded ? round($cost / $succeeded, 4) : null,
            'tasks_open' => $tasks->whereIn('status', ['todo', 'in_progress', 'review', 'blocked'])->count(),
            'tasks_done' => $done->count(),
            'tasks_overdue' => $tasks->filter->isOverdue()->count(),
            'accepted' => $accepted,
            'acceptance_rate' => $withDeliverable->count() ? round($accepted / $withDeliverable->count() * 100, 1) : null,
            'extra' => $extra,
            'outputs' => $succeeded + ($extra['count'] ?? 0),
            'series' => $series,
            'last_active_at' => $lastActive,
        ];
    }

    private static function studioOutput(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $clips = VideoUsage::whereBetween('created_at', [$from, $to])->get(['seconds', 'cost_usd', 'created_at']);
        $published = VideoProject::whereNotNull('published_at')->whereBetween('published_at', [$from, $to])->pluck('published_at')
            ->concat(SocialPost::whereNotNull('published_at')->whereBetween('published_at', [$from, $to])->pluck('published_at'));
        $byDay = fn (Collection $dates) => $dates->countBy(fn ($d) => $d->format('Y-m-d'))->all();

        return [
            'clips' => $clips->count(),
            'seconds' => (int) $clips->sum('seconds'),
            'video_cost' => (float) $clips->sum('cost_usd'),
            'series_clips' => $byDay($clips->pluck('created_at')),
            'last_clip' => $clips->max('created_at'),
            'published' => $published->count(),
            'series_published' => $byDay($published),
            'last_published' => $published->max(),
        ];
    }

    /** Các ngày trong khoảng (tối đa 90) để vẽ biểu đồ hoạt động. */
    private static function days(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay()->max($to->subDays(89)->startOfDay());

        return collect(CarbonPeriod::create($start, '1 day', $to->startOfDay()))->map(fn ($d) => $d->format('Y-m-d'))->all();
    }

    private static function avg(Collection $runs): ?float
    {
        $d = $runs->map(fn (AiRun $r) => $r->durationSeconds())->filter(fn ($x) => $x !== null);

        return $d->count() ? round($d->avg(), 1) : null;
    }
}
