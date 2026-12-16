@extends('layouts.app')
@section('title', 'Chi phí theo Agent')
@push('head')
<style>
    .ac-colors { --a0: #6366f1; --a1: #14b8a6; --a2: #f59e0b; --a3: #ec4899; --a4: #0ea5e9; --a5: #8b5cf6; --a6: #94a3b8; }
    .chart rect.ag-0, .legend i.ag-0, .ac-dot.ag-0 { fill: var(--a0); background: var(--a0); }
    .chart rect.ag-1, .legend i.ag-1, .ac-dot.ag-1 { fill: var(--a1); background: var(--a1); }
    .chart rect.ag-2, .legend i.ag-2, .ac-dot.ag-2 { fill: var(--a2); background: var(--a2); }
    .chart rect.ag-3, .legend i.ag-3, .ac-dot.ag-3 { fill: var(--a3); background: var(--a3); }
    .chart rect.ag-4, .legend i.ag-4, .ac-dot.ag-4 { fill: var(--a4); background: var(--a4); }
    .chart rect.ag-5, .legend i.ag-5, .ac-dot.ag-5 { fill: var(--a5); background: var(--a5); }
    .chart rect.ag-6, .legend i.ag-6, .ac-dot.ag-6 { fill: var(--a6); background: var(--a6); }
    .chart .col:hover rect[class*="ag-"] { filter: brightness(.9); }
    .ac-dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; vertical-align: -1px; }
    .ac-seg { display: inline-flex; border: 1px solid #cfd4dc; border-radius: 8px; overflow: hidden; }
    .ac-seg a { padding: 5px 12px; font-size: 13px; font-weight: 600; color: var(--text); border-left: 1px solid #cfd4dc; }
    .ac-seg a:first-child { border-left: 0; }
    .ac-seg a.on { background: var(--primary); color: #fff; }
    .ac-seg a:hover { text-decoration: none; }
    .ac-matrix td.num, .ac-matrix th.num { min-width: 86px; }
    .ac-matrix td.zero { color: #c0c6d0; }
    .ac-matrix tr.peak td { background: #fff8eb; }
    .ac-matrix tfoot td { font-weight: 700; border-top: 2px solid var(--border); }
    .share-bar { display: inline-block; width: 90px; height: 6px; background: #eef0f4; border-radius: 999px; overflow: hidden; vertical-align: middle; margin-right: 6px; }
    .share-bar > span { display: block; height: 100%; background: var(--primary); }
</style>
@endpush
@section('content')
@php
    $r = $report;
    $group = $r['group'];
    $groupName = mb_strtolower(\App\Support\UsageReport::GROUPS[$group]);
    $usd = fn ($x) => '$'.number_format((float) $x, $x > 0 && $x < 1 ? 4 : 2, ',', '.');
    $vnd = fn ($x) => number_format((float) $x * $rate, 0, ',', '.').' ₫';
    $num = fn ($x) => number_format((int) $x, 0, ',', '.');
    $short = fn ($x) => $x >= 1_000_000 ? rtrim(rtrim(number_format($x / 1_000_000, 1, ',', '.'), '0'), ',').'M' : ($x >= 1000 ? rtrim(rtrim(number_format($x / 1000, 1, ',', '.'), '0'), ',').'K' : (string) (int) $x);
    $query = array_filter(['preset' => $preset === 'custom' ? null : $preset, 'from' => $preset === 'custom' ? $r['from']->toDateString() : null,
        'to' => $preset === 'custom' ? $r['to']->toDateString() : null, 'group' => $group, 'agent' => $agentId], fn ($v) => $v !== null);
    $colorOf = $r['top']->pluck('id')->flip(); // id Agent → màu 0..5, "Khác" = 6
    $single = $agentId !== null;
    $one = $single ? $r['agents']->first() : null;

    $points = array_values(array_map(function ($m) use ($r, $colorOf, $usd, $single) {
        $parts = [];
        foreach ($r['top'] as $a) {
            $parts[] = ['v' => $m['cells'][$a['id']], 'c' => $single ? '' : 'ag-'.$colorOf[$a['id']]];
        }
        $parts[] = ['v' => $m['other'], 'c' => 'ag-6'];
        $tip = $m['title'].' — '.$usd($m['total']);
        if (! $single && $m['total'] > 0) {
            $tip .= ' ('.$r['top']->filter(fn ($a) => $m['cells'][$a['id']] > 0)->map(fn ($a) => $a['name'].' '.$usd($m['cells'][$a['id']]))->implode(' · ')
                .($m['other'] > 0 ? ' · Khác '.$usd($m['other']) : '').')';
        }

        return ['label' => $m['label'], 'value' => $m['total'], 'parts' => $parts, 'tip' => $tip];
    }, $r['matrix']));
    $rows = array_reverse($r['matrix'], true); // kỳ mới nhất lên đầu
    $peakKey = $r['peak'] && $r['peak']['total'] > 0 ? $r['peak']['key'] : null;
@endphp

<div class="page-head">
    <div>
        <h1>💰 Chi phí theo Agent{{ $single ? ': '.($one['name'] ?? ($agent?->name ?? 'Không gắn Agent')) : '' }}</h1>
        <p class="muted">Từ {{ $r['from']->format('d/m/Y') }} đến {{ $r['to']->format('d/m/Y') }} · gộp theo {{ $groupName }} · gồm <strong>AI viết</strong> (theo token) và <strong>làm phim AI</strong> (tính cho Đạo diễn phim AI).</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn btn-secondary" href="{{ route('reports.usage') }}">📊 Token &amp; chi phí</a>
        <a class="btn btn-secondary" href="{{ route('reports.agent_costs.export', $query) }}">⬇ Xuất CSV</a>
    </div>
</div>

<div class="card filters" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
    @foreach(\App\Http\Controllers\Web\ReportController::PRESETS as $k => $label)
        <a class="btn btn-sm {{ $preset === $k ? '' : 'btn-secondary' }}" href="{{ route('reports.agent_costs', array_filter(['preset' => $k, 'agent' => $agentId], fn ($v) => $v !== null)) }}">{{ $label }}</a>
    @endforeach
    <form method="GET" action="{{ route('reports.agent_costs') }}" class="inline-form" style="margin-left:auto">
        <label for="from" class="small muted">Từ</label><input id="from" type="date" name="from" value="{{ $r['from']->toDateString() }}">
        <label for="to" class="small muted">đến</label><input id="to" type="date" name="to" value="{{ $r['to']->toDateString() }}">
        <label for="agent" class="small muted">Agent</label>
        <select id="agent" name="agent">
            <option value="">Tất cả Agent</option>
            @foreach($agentOptions as $opt)
                <option value="{{ $opt->id }}" @selected($agentId === $opt->id)>{{ $opt->name }}</option>
            @endforeach
            <option value="0" @selected($agentId === 0)>Không gắn Agent</option>
        </select>
        <input type="hidden" name="group" value="{{ $group }}">
        <button class="btn btn-sm">Xem</button>
    </form>
</div>

<div class="grid grid-4">
    <div class="card stat"><div class="label">Tổng chi phí</div><div class="value">{{ $usd($r['total']) }}</div>
        <div class="small muted">≈ {{ $vnd($r['total']) }}</div></div>
    <div class="card stat"><div class="label">Trung bình mỗi {{ $groupName }}</div><div class="value">{{ $usd($r['avg_per_bucket']) }}</div>
        <div class="small muted">{{ $r['bucket_count'] }} {{ $groupName }} · ≈ {{ $vnd($r['avg_per_bucket']) }}</div></div>
    <div class="card stat"><div class="label">{{ ucfirst($groupName) }} tốn nhất</div><div class="value">{{ $peakKey ? $usd($r['peak']['total']) : '—' }}</div>
        <div class="small muted">{{ $peakKey ? $r['peak']['title'] : 'Chưa phát sinh chi phí' }}</div></div>
    @if($single)
        <div class="card stat"><div class="label">Lần chạy / token</div><div class="value">{{ $num($r['runs']) }}</div>
            <div class="small muted">{{ $short($r['tokens']) }} token{{ $one && $one['clips'] ? ' · '.$one['clips'].' cảnh phim' : '' }}</div></div>
    @else
        @php $topAgent = $r['agents']->first(); @endphp
        <div class="card stat"><div class="label">Agent tốn nhất</div><div class="value" style="font-size:20px">{{ $topAgent && $topAgent['cost'] > 0 ? $topAgent['name'] : '—' }}</div>
            <div class="small muted">{{ $topAgent && $topAgent['cost'] > 0 ? $usd($topAgent['cost']).' · '.round($topAgent['cost'] / max($r['total'], 0.000001) * 100).'% tổng' : 'Chưa phát sinh chi phí' }}</div></div>
    @endif
</div>

<div class="card ac-colors">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px">
        <h2 style="margin:0">Chi phí theo {{ $groupName }}</h2>
        <nav class="ac-seg" aria-label="Gộp theo">
            @foreach(\App\Support\UsageReport::GROUPS as $g => $label)
                <a href="{{ route('reports.agent_costs', array_merge($query, ['group' => $g])) }}" @class(['on' => $group === $g])>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
    @unless($single)
        <div class="legend">
            @foreach($r['top'] as $a)
                <span><i class="ag-{{ $colorOf[$a['id']] }}"></i>{{ $a['name'] }}</span>
            @endforeach
            @if($r['has_other'])
                <span><i class="ag-6"></i>Khác</span>
            @endif
        </div>
    @endunless
    @include('reports._bars', ['points' => $points, 'fmt' => fn ($x) => '$'.rtrim(rtrim(number_format($x, 3, ',', '.'), '0'), ','), 'title' => 'Chi phí theo '.$groupName])
    @if($group === 'day' && request('group') === 'day' && $r['bucket_count'] < ($r['from']->diffInDays($r['to']) + 1))
        <p class="small muted">Khoảng thời gian dài hơn 92 ngày nên được gộp theo tháng.</p>
    @endif
</div>

@unless($single)
<div class="card table-wrap">
    <h2>Tổng theo Agent</h2>
    @if($r['agents']->isEmpty())
        <p class="empty">Chưa có chi phí trong khoảng thời gian này.</p>
    @else
    <table>
        <thead><tr><th>Agent</th><th class="num">Lần chạy</th><th class="num">Token</th><th class="num">AI viết</th><th class="num">Làm phim</th><th class="num">Tổng</th><th class="num">≈ VND</th><th class="num">TB / {{ $groupName }}</th><th>Tỷ trọng</th><th></th></tr></thead>
        <tbody>
        @foreach($r['agents'] as $a)
            <tr>
                <td><span class="ac-dot ac-colors ag-{{ $colorOf[$a['id']] ?? 6 }}"></span>{{ $a['name'] }}
                    @if($a['failed'])
                        <div class="small muted">{{ $a['failed'] }} lần lỗi</div>
                    @endif
                </td>
                <td class="num">{{ $num($a['runs']) }}</td>
                <td class="num">{{ $short($a['input_tokens'] + $a['output_tokens']) }}</td>
                <td class="num">{{ $usd($a['ai_cost']) }}</td>
                <td class="num">{{ $a['clips'] ? $usd($a['video_cost']) : '—' }}
                    @if($a['clips'])
                        <div class="small muted">{{ $a['clips'] }} cảnh</div>
                    @endif
                </td>
                <td class="num"><strong>{{ $usd($a['cost']) }}</strong></td>
                <td class="num">{{ $vnd($a['cost']) }}</td>
                <td class="num">{{ $usd($a['avg_per_bucket']) }}</td>
                <td><span class="share-bar"><span style="width: {{ round($a['cost'] / max($r['total'], 0.000001) * 100, 1) }}%"></span></span><span class="small muted">{{ round($a['cost'] / max($r['total'], 0.000001) * 100) }}%</span></td>
                <td><a class="small" href="{{ route('reports.agent_costs', array_merge($query, ['agent' => $a['id']])) }}">Theo {{ $groupName }} →</a></td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr class="total"><td>Tổng</td><td class="num">{{ $num($r['runs']) }}</td><td class="num">{{ $short($r['tokens']) }}</td>
            <td class="num">{{ $usd($r['ai_cost']) }}</td><td class="num">{{ $usd($r['video_cost']) }}</td><td class="num">{{ $usd($r['total']) }}</td>
            <td class="num">{{ $vnd($r['total']) }}</td><td class="num">{{ $usd($r['avg_per_bucket']) }}</td><td></td><td></td></tr></tfoot>
    </table>
    @endif
</div>

<div class="card table-wrap ac-colors">
    <h2>Bảng chi phí theo {{ $groupName }} × Agent</h2>
    @if($r['top']->isEmpty())
        <p class="empty">Chưa có chi phí trong khoảng thời gian này.</p>
    @else
    <table class="ac-matrix">
        <thead><tr><th>{{ \App\Support\UsageReport::GROUPS[$group] }}</th>
            @foreach($r['top'] as $a)
                <th class="num"><span class="ac-dot ag-{{ $colorOf[$a['id']] }}"></span>{{ $a['name'] }}</th>
            @endforeach
            @if($r['has_other'])
                <th class="num"><span class="ac-dot ag-6"></span>Khác</th>
            @endif
            <th class="num">Tổng</th><th class="num">≈ VND</th></tr></thead>
        <tbody>
        @foreach($rows as $k => $m)
            <tr @class(['peak' => (string) $k === $peakKey])>
                <td>{{ $m['title'] }}</td>
                @foreach($r['top'] as $a)
                    <td @class(['num', 'zero' => ! $m['cells'][$a['id']]])>{{ $m['cells'][$a['id']] ? $usd($m['cells'][$a['id']]) : '—' }}</td>
                @endforeach
                @if($r['has_other'])
                    <td @class(['num', 'zero' => ! $m['other']])>{{ $m['other'] ? $usd($m['other']) : '—' }}</td>
                @endif
                <td class="num"><strong>{{ $m['total'] ? $usd($m['total']) : '—' }}</strong></td>
                <td class="num">{{ $m['total'] ? $vnd($m['total']) : '—' }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr><td>Tổng</td>
            @foreach($r['top'] as $a)
                <td class="num">{{ $usd($a['cost']) }}</td>
            @endforeach
            @if($r['has_other'])
                <td class="num">{{ $usd($r['agents']->reject(fn ($a) => $colorOf->has($a['id']))->sum('cost')) }}</td>
            @endif
            <td class="num">{{ $usd($r['total']) }}</td><td class="num">{{ $vnd($r['total']) }}</td></tr></tfoot>
    </table>
    <p class="small muted" style="margin:8px 0 0">{{ \App\Support\AgentCostReport::TOP }} Agent tốn nhất hiển thị riêng, còn lại gộp vào "Khác". Dòng tô vàng là {{ $groupName }} tốn nhất.</p>
    @endif
</div>
@else
<div class="card table-wrap">
    <h2>Chi tiết theo {{ $groupName }}</h2>
    @if(! $one)
        <p class="empty">Agent này chưa phát sinh chi phí trong khoảng thời gian này.</p>
    @else
    <table class="ac-matrix">
        <thead><tr><th>{{ \App\Support\UsageReport::GROUPS[$group] }}</th><th class="num">Lần chạy</th><th class="num">Thành công</th><th class="num">Lỗi</th><th class="num">Token vào</th><th class="num">Token ra</th><th class="num">AI viết</th>
            @if($one['clips'])
                <th class="num">Làm phim</th>
            @endif
            <th class="num">Tổng</th><th class="num">≈ VND</th></tr></thead>
        <tbody>
        @foreach(array_reverse($one['rows'], true) as $k => $row)
            @php $c = $row['ai_cost'] + $row['video_cost']; @endphp
            <tr @class(['peak' => (string) $k === $peakKey])>
                <td>{{ $r['matrix'][$k]['title'] }}</td>
                <td @class(['num', 'zero' => ! $row['runs']])>{{ $num($row['runs']) }}</td>
                <td @class(['num', 'zero' => ! $row['succeeded']])>{{ $num($row['succeeded']) }}</td>
                <td @class(['num', 'zero' => ! $row['failed']])>{{ $num($row['failed']) }}</td>
                <td @class(['num', 'zero' => ! $row['input_tokens']])>{{ $num($row['input_tokens']) }}</td>
                <td @class(['num', 'zero' => ! $row['output_tokens']])>{{ $num($row['output_tokens']) }}</td>
                <td @class(['num', 'zero' => ! $row['ai_cost']])>{{ $usd($row['ai_cost']) }}</td>
                @if($one['clips'])
                    <td @class(['num', 'zero' => ! $row['video_cost']])>{{ $usd($row['video_cost']) }}{{ $row['clips'] ? ' · '.$row['clips'].' cảnh' : '' }}</td>
                @endif
                <td class="num"><strong>{{ $c ? $usd($c) : '—' }}</strong></td>
                <td class="num">{{ $c ? $vnd($c) : '—' }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr><td>Tổng</td><td class="num">{{ $num($one['runs']) }}</td><td class="num">{{ $num($one['succeeded']) }}</td><td class="num">{{ $num($one['failed']) }}</td>
            <td class="num">{{ $num($one['input_tokens']) }}</td><td class="num">{{ $num($one['output_tokens']) }}</td><td class="num">{{ $usd($one['ai_cost']) }}</td>
            @if($one['clips'])
                <td class="num">{{ $usd($one['video_cost']) }}</td>
            @endif
            <td class="num">{{ $usd($one['cost']) }}</td><td class="num">{{ $vnd($one['cost']) }}</td></tr></tfoot>
    </table>
    @endif
    <p class="small" style="margin:10px 0 0"><a href="{{ route('reports.agent_costs', array_diff_key($query, ['agent' => 1])) }}">← Xem tất cả Agent</a>
        @if($agentId)
            @can('agents.view')
                · <a href="{{ route('agents.performance', $agentId) }}">Hiệu suất làm việc của Agent →</a>
            @endcan
        @endif
    </p>
</div>
@endunless

<p class="small muted">Chi phí AI viết là <strong>ước tính</strong> theo bảng giá trong <code>config/ai.php</code>; làm phim theo <code>config/studio.php</code>. Quy đổi VND theo tỷ giá {{ number_format($rate, 0, ',', '.') }} ₫/USD (<code>AI_USD_VND_RATE</code>). Đối chiếu hóa đơn thật của nhà cung cấp AI.</p>
@endsection
