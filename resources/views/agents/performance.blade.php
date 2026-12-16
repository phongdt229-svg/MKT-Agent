@extends('layouts.app')
@section('title', 'Hiệu suất · '.$agent->name)
@include('agents.partials.styles')
@section('content')
@php
    $s = $stats;
    $num = fn ($x) => number_format((int) $x, 0, ',', '.');
    $usd = fn ($x) => '$'.number_format((float) $x, $x > 0 && $x < 1 ? 4 : 2, ',', '.');
    $short = fn ($x) => $x >= 1_000_000 ? rtrim(rtrim(number_format($x / 1_000_000, 1, ',', '.'), '0'), ',').'M' : ($x >= 1000 ? rtrim(rtrim(number_format($x / 1000, 1, ',', '.'), '0'), ',').'K' : (string) (int) $x);
    $sec = fn ($x) => match (true) {
        $x === null => '—',
        $x < 0.1 => '< 0,1 giây',
        $x >= 60 => floor($x / 60).' phút '.round(fmod($x, 60)).' giây',
        default => rtrim(rtrim(number_format($x, 1, ',', '.'), '0'), ',').' giây',
    };
    $status = $live['status'] ?? 'offline';
    $max = max(1, ...array_values($s['series'] ?: [0]));
    $nDays = count($s['series']);
    $every = $nDays > 31 ? 7 : ($nDays > 14 ? 3 : 1);
@endphp

<p class="small"><a href="{{ route('agents.dashboard', ['period' => $period]) }}">← Đội ngũ Agent AI</a></p>

<div class="ad-hero">
    <div class="head">
        <div style="display:flex;gap:14px;align-items:center">
            @include('agents.partials.avatar', ['agent' => $agent, 'size' => 'lg', 'status' => $status])
            <div>
                <h1>{{ $agent->name }}</h1>
                <div class="sub">{{ $agent->role }} · <code style="color:#dfe5ff">{{ $agent->code }}</code> · v{{ $agent->version }} · {{ $agent->provider?->name ?? 'Chưa có Provider' }} / {{ $agent->effectiveModel() ?? '—' }}</div>
                <div style="margin-top:8px"><span class="ad-pill s-{{ $status }}">{{ $labels[$status] }}</span>
                    @if($live['activity'] ?? null)
                        <span class="sub" style="margin-left:6px">{{ $live['activity'] }}{{ $live['since'] ? ' · từ '.$live['since']->diffForHumans() : '' }}</span>
                    @endif
                </div>
            </div>
        </div>
        <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end">
            <nav class="ad-periods" aria-label="Khoảng thời gian">
                @foreach(\App\Support\AgentPerformance::PERIODS as $k => $label)
                    <a href="{{ route('agents.performance', [$agent, 'period' => $k]) }}" @class(['on' => $period === $k])>{{ $label }}</a>
                @endforeach
            </nav>
            <div style="display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">
                @can('reports.view')
                    <a class="btn btn-sm btn-secondary" href="{{ route('reports.agent_costs', ['agent' => $agent->id, 'preset' => '30d']) }}">💰 Chi phí theo ngày / tháng / năm</a>
                @endcan
                @can('agents.manage')
                    <a class="btn btn-sm btn-secondary" href="{{ route('agents.edit', $agent) }}">⚙️ Cấu hình Agent</a>
                @endcan
            </div>
        </div>
    </div>
    <div class="ad-kpis">
        <div class="ad-kpi"><div class="k">Lần chạy AI</div><div class="v">{{ $num($s['runs']) }}</div><div class="h">{{ $num($s['failed']) }} lỗi · {{ $num($s['revisions']) }} làm lại</div></div>
        <div class="ad-kpi"><div class="k">Tỷ lệ thành công</div><div class="v">{{ $s['success_rate'] !== null ? $s['success_rate'].'%' : '—' }}</div><div class="h">{{ $num($s['succeeded']) }} lần đạt</div></div>
        <div class="ad-kpi"><div class="k">Thời gian TB</div><div class="v">{{ $sec($s['avg_seconds']) }}</div><div class="h">95% xong trong {{ $sec($s['p95_seconds']) }}</div></div>
        <div class="ad-kpi"><div class="k">Nhiệm vụ</div><div class="v">{{ $s['tasks_done'] }}</div><div class="h">hoàn thành · {{ $s['tasks_open'] }} đang mở{{ $s['tasks_overdue'] ? ' · '.$s['tasks_overdue'].' trễ' : '' }}</div></div>
        <div class="ad-kpi"><div class="k">Được nghiệm thu</div><div class="v">{{ $s['acceptance_rate'] !== null ? $s['acceptance_rate'].'%' : '—' }}</div><div class="h">{{ $s['accepted'] }} bản bàn giao được chấp nhận</div></div>
        <div class="ad-kpi"><div class="k">Chi phí</div><div class="v">{{ $usd($s['cost']) }}</div><div class="h">{{ $short($s['tokens']) }} token{{ $s['cost_per_success'] !== null ? ' · '.$usd($s['cost_per_success']).'/kết quả' : '' }}</div></div>
    </div>
</div>

@if($s['extra'])
    <div class="alert alert-info">Phòng sản xuất: <strong>{{ $num($s['extra']['count']) }} {{ $s['extra']['label'] }}</strong> trong kỳ
        @if($s['extra']['seconds'])
            · {{ $sec($s['extra']['seconds']) }} video · chi phí làm phim {{ $usd($s['extra']['cost']) }}
        @endif
    </div>
@endif

<div class="card">
    <h2>📈 Khối lượng công việc theo ngày</h2>
    <div class="ad-chart" role="img" aria-label="Số lần làm việc mỗi ngày, tổng {{ array_sum($s['series']) }}">
        @foreach($s['series'] as $day => $v)
            <div class="col" title="{{ \Carbon\Carbon::parse($day)->format('d/m') }}: {{ $v }}">
                <div @class(['b', 'zero' => ! $v]) style="height: {{ max(2, round($v / $max * 100)) }}%"></div>
                <div class="l">{{ $loop->index % $every === 0 ? \Carbon\Carbon::parse($day)->format('d/m') : '' }}</div>
            </div>
        @endforeach
    </div>
</div>

<div class="grid grid-2">
    <div class="card table-wrap">
        <h2>Theo loại công việc</h2>
        @if($s['by_type']->isEmpty())
            <p class="empty">Chưa có lần chạy nào trong kỳ.</p>
        @else
        <table>
            <thead><tr><th>Công việc</th><th class="num">Lần</th><th class="num">Thành công</th><th class="num">TB / lần</th><th class="num">Chi phí</th></tr></thead>
            <tbody>
            @foreach($s['by_type'] as $t)
                <tr><td>{{ $t['name'] }}</td><td class="num">{{ $num($t['runs']) }}</td>
                    <td class="num">{{ $t['success_rate'] !== null ? $t['success_rate'].'%' : '—' }}</td>
                    <td class="num">{{ $sec($t['avg_seconds']) }}</td><td class="num">{{ $usd($t['cost']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        @endif
        @if($s['by_model']->count() > 1)
            <h3>Theo model</h3>
            <table>
                <thead><tr><th>Model</th><th class="num">Lần</th><th class="num">TB / lần</th><th class="num">Chi phí</th></tr></thead>
                <tbody>
                @foreach($s['by_model'] as $m)
                    <tr><td><code>{{ $m['name'] }}</code></td><td class="num">{{ $num($m['runs']) }}</td><td class="num">{{ $sec($m['avg_seconds']) }}</td><td class="num">{{ $usd($m['cost']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card table-wrap">
        <h2>Lỗi thường gặp</h2>
        @if($s['errors']->isEmpty())
            <p class="empty">✅ Không có lỗi trong kỳ.</p>
        @else
        <table>
            <thead><tr><th>Mã lỗi</th><th class="num">Số lần</th><th>Gần nhất</th></tr></thead>
            <tbody>
            @foreach($s['errors'] as $e)
                <tr><td><code>{{ $e['code'] }}</code><div class="small muted">{{ \Illuminate\Support\Str::limit($e['last']->error_message, 90) }}</div></td>
                    <td class="num">{{ $e['count'] }}</td>
                    <td><a href="{{ route('ai.runs.show', $e['last']) }}">{{ $e['last']->created_at->format('d/m H:i') }}</a></td></tr>
            @endforeach
            </tbody>
        </table>
        @endif

        <h3>Nhiệm vụ đang mở</h3>
        @if($s['open_tasks']->isEmpty())
            <p class="empty">Không có nhiệm vụ đang mở.</p>
        @else
        <ul class="ad-feed">
            @foreach($s['open_tasks']->take(8) as $t)
                <li><div class="t"><a href="{{ route('tasks.show', $t) }}">{{ $t->title }}</a>
                    <div class="small muted">{{ $t->statusLabel() }}{{ $t->campaign ? ' · '.$t->campaign->name : '' }}{{ $t->due_at ? ' · hạn '.$t->due_at->format('d/m') : '' }}
                        @if($t->isOverdue())
                            <span class="badge badge-red">Trễ hạn</span>
                        @endif
                    </div></div></li>
            @endforeach
        </ul>
        @endif
    </div>
</div>

<div class="card table-wrap">
    <h2>15 lần chạy gần nhất</h2>
    @if($s['recent_runs']->isEmpty())
        <p class="empty">Chưa có lần chạy nào trong kỳ.</p>
    @else
    <table>
        <thead><tr><th>Thời điểm</th><th>Công việc</th><th>Trạng thái</th><th class="num">Thời gian</th><th class="num">Token</th><th class="num">Chi phí</th><th>Người yêu cầu</th></tr></thead>
        <tbody>
        @foreach($s['recent_runs'] as $r)
            <tr>
                <td class="small">{{ $r->created_at->format('d/m H:i') }}</td>
                <td><a href="{{ route('ai.runs.show', $r) }}">{{ $r->typeLabel() }}</a>
                    <div class="small muted">{{ \Illuminate\Support\Str::limit($r->task?->title ?? $r->videoProject?->title ?? $r->plan?->title ?? '', 50) }}</div></td>
                <td><span @class(['badge', 'badge-green' => $r->status === 'succeeded', 'badge-red' => in_array($r->status, ['failed', 'timeout'], true), 'badge-blue' => in_array($r->status, ['queued', 'running'], true)])>{{ $r->statusLabel() }}</span></td>
                <td class="num">{{ $sec($r->durationSeconds()) }}</td>
                <td class="num">{{ $num((int) $r->input_tokens + (int) $r->output_tokens) }}</td>
                <td class="num">{{ $usd($r->estimated_cost) }}</td>
                <td class="small">{{ $r->requester?->name ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>
@endsection
