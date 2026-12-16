@extends('layouts.app')
@section('title', 'Đội ngũ Agent AI')
@include('agents.partials.styles')
@section('content')
@php
    $num = fn ($x) => number_format((int) $x, 0, ',', '.');
    $usd = fn ($x) => '$'.number_format((float) $x, $x > 0 && $x < 1 ? 4 : 2, ',', '.');
    $short = fn ($x) => $x >= 1_000_000 ? rtrim(rtrim(number_format($x / 1_000_000, 1, ',', '.'), '0'), ',').'M' : ($x >= 1000 ? rtrim(rtrim(number_format($x / 1000, 1, ',', '.'), '0'), ',').'K' : (string) (int) $x);
    $sec = fn ($x) => match (true) {
        $x === null => '—',
        $x < 0.1 => '< 0,1s',
        $x >= 60 => floor($x / 60).'p '.round(fmod($x, 60)).'s',
        default => rtrim(rtrim(number_format($x, 1, ',', '.'), '0'), ',').'s',
    };
    $rateClass = fn ($r) => $r === null ? '' : ($r >= 90 ? '' : ($r >= 75 ? 'warn' : 'bad'));
    $busy = $live->whereIn('status', \App\Support\AgentLiveStatus::BUSY)->count();
    $online = $live->where('status', '!=', 'offline')->count();
    // Agent đang bận lên đầu, sau đó theo khối lượng công việc trong kỳ
    $order = ['working' => 0, 'thinking' => 0, 'reviewing' => 1, 'blocked' => 1, 'idle' => 2, 'offline' => 3];
    $cards = $live->sortBy(fn ($row) => [$order[$row['status']], -($stats[$row['agent']->id]['outputs'] ?? 0)]);
@endphp

<div class="ad-hero">
    <div class="head">
        <div>
            <h1>🤖 Đội ngũ Agent AI</h1>
            <div class="sub"><span class="ad-live-dot"></span><span data-live-busy>{{ $busy }}</span> đang làm việc · <span data-live-online>{{ $online }}</span>/{{ $live->count() }} sẵn sàng · cập nhật <span data-live-time>{{ now()->format('H:i:s') }}</span></div>
        </div>
        <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end">
        <nav class="ad-periods" aria-label="Khoảng thời gian">
            @foreach(\App\Support\AgentPerformance::PERIODS as $k => $label)
                <a href="{{ route('agents.dashboard', ['period' => $k]) }}" @class(['on' => $period === $k])>{{ $label }}</a>
            @endforeach
        </nav>
            @can('agents.manage')
                <a class="btn btn-sm btn-secondary" href="{{ route('agents.generate') }}">✨ Tạo Agent mới từ mô tả</a>
            @endcan
        </div>
    </div>
    <div class="ad-kpis">
        <div class="ad-kpi"><div class="k">Lần chạy AI</div><div class="v">{{ $num($totals['runs']) }}</div><div class="h">{{ $num($totals['failed']) }} lỗi</div></div>
        <div class="ad-kpi"><div class="k">Tỷ lệ thành công</div><div class="v">{{ $totals['success_rate'] !== null ? $totals['success_rate'].'%' : '—' }}</div><div class="h">{{ $num($totals['succeeded']) }} lần đạt</div></div>
        <div class="ad-kpi"><div class="k">Thời gian TB</div><div class="v">{{ $sec($totals['avg_seconds']) }}</div><div class="h">mỗi lần chạy</div></div>
        <div class="ad-kpi"><div class="k">Sản phẩm đầu ra</div><div class="v">{{ $num($totals['outputs']) }}</div><div class="h">kết quả AI, cảnh phim, bài đăng</div></div>
        <div class="ad-kpi"><div class="k">Nhiệm vụ</div><div class="v">{{ $num($totals['tasks_done']) }}</div><div class="h">hoàn thành · {{ $num($totals['tasks_open']) }} đang mở</div></div>
        <div class="ad-kpi"><div class="k">Chi phí</div><div class="v">{{ $usd($totals['cost']) }}</div><div class="h">{{ $short($totals['tokens']) }} token</div></div>
    </div>
</div>

<div class="ad-section">
    <h2>Ai đang làm gì</h2>
    <span class="small muted">Tự cập nhật mỗi 10 giây · số liệu trên thẻ tính trong {{ mb_strtolower(\App\Support\AgentPerformance::PERIODS[$period]) }}</span>
</div>
<div class="ad-grid">
    @foreach($cards as $id => $row)
        @php $a = $row['agent']; $s = $stats[$id]; @endphp
        <article @class(['ad-card', 'is-busy' => in_array($row['status'], \App\Support\AgentLiveStatus::BUSY, true), 'is-offline' => $row['status'] === 'offline']) data-agent="{{ $id }}">
            <div class="top">
                @include('agents.partials.avatar', ['agent' => $a, 'status' => $row['status']])
                <div class="who">
                    <a class="name" href="{{ route('agents.performance', [$a, 'period' => $period]) }}">{{ $a->name }}</a>
                    <div class="role" title="{{ $a->role }}">{{ $a->role }}</div>
                </div>
                <span class="ad-pill s-{{ $row['status'] }}" data-live-pill>{{ $labels[$row['status']] }}</span>
            </div>
            <div @class(['ad-activity', 'empty' => ! $row['activity']]) data-live-activity>{{ $row['activity'] ?? ($row['status'] === 'offline' ? 'Agent đã tắt hoặc Provider không hoạt động' : 'Chưa có việc — sẵn sàng nhận nhiệm vụ') }}</div>
            <div class="ad-metrics">
                <div class="m"><b>{{ $num($s['extra'] ? $s['outputs'] : $s['runs']) }}</b><span>{{ $s['extra'] ? 'sản phẩm' : 'lần chạy' }}</span></div>
                <div class="m"><b>{{ $s['success_rate'] !== null ? round($s['success_rate']).'%' : '—' }}</b><span>thành công</span></div>
                <div class="m"><b>{{ $sec($s['avg_seconds']) }}</b><span>TB / lần</span></div>
                <div class="m"><b>{{ $s['tasks_open'] }}</b><span>việc đang mở</span></div>
            </div>
            @if($s['success_rate'] !== null)
                <div class="ad-bar {{ $rateClass($s['success_rate']) }}" title="Tỷ lệ thành công {{ $s['success_rate'] }}%"><span style="width: {{ $s['success_rate'] }}%"></span></div>
            @endif
            @include('agents.partials.spark', ['series' => $s['series'], 'id' => 'a'.$id])
            <div class="ad-foot">
                <span>{{ $a->effectiveModel() ?? 'Chưa chọn model' }}</span>
                <span>{{ $s['last_active_at'] ? 'Hoạt động '.$s['last_active_at']->diffForHumans() : 'Chưa hoạt động trong kỳ' }}</span>
            </div>
        </article>
    @endforeach
</div>

<div>
    <div class="card table-wrap">
        <h2>🏆 Bảng xếp hạng hiệu suất</h2>
        @if($ranking->isEmpty())
            <p class="empty">Chưa có Agent nào làm việc trong khoảng thời gian này.</p>
        @else
        <table class="ad-rank">
            <thead><tr><th>#</th><th>Agent</th><th class="num">Sản phẩm</th><th class="num">Thành công</th><th class="num">Làm lại</th><th class="num">TB / lần</th><th class="num">Nhiệm vụ xong</th><th class="num">Chi phí</th><th class="num">$/kết quả</th></tr></thead>
            <tbody>
            @foreach($ranking as $i => $id)
                @php $a = $live[$id]['agent']; $s = $stats[$id]; @endphp
                <tr>
                    <td class="pos">{{ $loop->iteration }}</td>
                    <td><div class="agent">@include('agents.partials.avatar', ['agent' => $a])<a href="{{ route('agents.performance', [$a, 'period' => $period]) }}">{{ $a->name }}</a></div></td>
                    <td class="num"><strong>{{ $num($s['outputs']) }}</strong>
                        @if($s['extra'])
                            <div class="small muted">{{ $s['extra']['count'] }} {{ $s['extra']['label'] }}</div>
                        @endif
                    </td>
                    <td class="num">{{ $s['success_rate'] !== null ? $s['success_rate'].'%' : '—' }}
                        @if($s['failed'])
                            <div class="small muted">{{ $s['failed'] }} lỗi</div>
                        @endif
                    </td>
                    <td class="num" title="Tỷ lệ phải chạy lại / chỉnh sửa theo yêu cầu">{{ $s['revision_rate'] !== null ? $s['revision_rate'].'%' : '—' }}</td>
                    <td class="num">{{ $sec($s['avg_seconds']) }}</td>
                    <td class="num">{{ $s['tasks_done'] }}
                        @if($s['tasks_overdue'])
                            <div class="small" style="color: var(--danger)">{{ $s['tasks_overdue'] }} trễ hạn</div>
                        @endif
                    </td>
                    <td class="num">{{ $usd($s['cost']) }}</td>
                    <td class="num">{{ $s['cost_per_success'] !== null ? $usd($s['cost_per_success']) : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="small muted" style="margin:10px 0 0">Xếp theo số sản phẩm đầu ra (kết quả AI thành công, cộng cảnh phim đã dựng / bài đã đăng của phòng sản xuất). "Làm lại" = phần trăm lần chạy là chỉnh sửa theo yêu cầu, càng thấp càng tốt.</p>
        @endif
    </div>

    <div class="card">
        <h2>⚡ Hoạt động gần đây</h2>
        @if($feed->isEmpty())
            <p class="empty">Chưa có hoạt động.</p>
        @else
        <ul class="ad-feed cols">
            @foreach($feed as $run)
                @php $state = match ($run->status) { 'succeeded' => ['ok', '✓'], 'failed', 'timeout', 'cancelled' => ['err', '!'], default => ['run', '…'] }; @endphp
                <li>
                    <span class="ic {{ $state[0] }}" aria-hidden="true">{{ $state[1] }}</span>
                    <div class="t">
                        <strong>{{ $run->agent?->name }}</strong> · <a href="{{ route('ai.runs.show', $run) }}">{{ $run->typeLabel() }}</a>
                        <div class="small muted">{{ \Illuminate\Support\Str::limit($run->task?->title ?? $run->videoProject?->title ?? $run->plan?->title ?? '', 48) }}</div>
                        <div class="small muted">{{ $run->statusLabel() }}{{ $run->durationSeconds() !== null ? ' · '.$sec($run->durationSeconds()) : '' }} · {{ $run->created_at->diffForHumans() }}</div>
                    </div>
                </li>
            @endforeach
        </ul>
        @endif
    </div>
</div>

<script>
(() => {
    const url = @json(route('agents.dashboard.live'));
    const busyStates = ['working', 'thinking'];
    async function refresh() {
        if (document.hidden) return;
        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            document.querySelector('[data-live-busy]').textContent = data.busy;
            document.querySelector('[data-live-online]').textContent = data.online;
            document.querySelector('[data-live-time]').textContent = data.updated_at;
            for (const [id, a] of Object.entries(data.agents)) {
                const card = document.querySelector(`[data-agent="${id}"]`);
                if (!card) continue;
                const pill = card.querySelector('[data-live-pill]');
                pill.className = 'ad-pill s-' + a.status;
                pill.textContent = a.label;
                card.querySelector('[data-live-dot]').className = 'st s-' + a.status;
                const act = card.querySelector('[data-live-activity]');
                act.textContent = a.activity || (a.status === 'offline' ? 'Agent đã tắt hoặc Provider không hoạt động' : 'Chưa có việc — sẵn sàng nhận nhiệm vụ');
                act.classList.toggle('empty', !a.activity);
                card.classList.toggle('is-busy', busyStates.includes(a.status));
                card.classList.toggle('is-offline', a.status === 'offline');
            }
        } catch (e) { /* mất mạng tạm thời: thử lại lần sau */ }
    }
    setInterval(refresh, 10000);
})();
</script>
@endsection
