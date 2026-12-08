@extends('layouts.app')
@section('title', 'Token & chi phí AI')
@section('content')
@php
    $s = $report['summary'];
    $b = $report['budget'];
    $usd = fn ($v) => '$'.number_format((float) $v, $v > 0 && $v < 1 ? 4 : 2, ',', '.');
    $vnd = fn ($v) => number_format((float) $v * $rate, 0, ',', '.').' ₫';
    $num = fn ($v) => number_format((int) $v, 0, ',', '.');
    $short = fn ($v) => $v >= 1_000_000 ? rtrim(rtrim(number_format($v / 1_000_000, 1, ',', '.'), '0'), ',').'M' : ($v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1, ',', '.'), '0'), ',').'K' : (string) (int) $v);
    $days = $report['by_day'];
    $costPoints = array_map(fn ($d) => [
        'label' => \Illuminate\Support\Carbon::parse($d['date'])->format('d/m'),
        'value' => $d['cost'],
        'tip' => \Illuminate\Support\Carbon::parse($d['date'])->format('d/m/Y').' — '.$usd($d['cost']).' · '.$d['runs'].' lần chạy',
    ], $days);
    $tokenPoints = array_map(fn ($d) => [
        'label' => \Illuminate\Support\Carbon::parse($d['date'])->format('d/m'),
        'value' => $d['input_tokens'] + $d['output_tokens'],
        'tip' => \Illuminate\Support\Carbon::parse($d['date'])->format('d/m/Y').' — '.$num($d['input_tokens'] + $d['output_tokens']).' token (vào '.$num($d['input_tokens']).' · ra '.$num($d['output_tokens']).')',
    ], $days);
    $query = request()->only(['preset', 'from', 'to']);
    $budgetClass = $b['percent'] === null ? '' : ($b['percent'] >= 100 ? 'crit' : ($b['percent'] >= 80 ? 'warn' : ''));
@endphp

<div class="page-head">
    <div>
        <h1>📊 Token & chi phí AI</h1>
        <p class="muted">Từ {{ $report['from']->format('d/m/Y') }} đến {{ $report['to']->format('d/m/Y') }} · chi phí ước tính theo bảng giá trong <code>config/ai.php</code>.</p>
    </div>
    <a class="btn btn-secondary" href="{{ route('reports.usage.export', $query) }}">⬇ Xuất CSV</a>
</div>

<div class="card filters" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
    @foreach(\App\Http\Controllers\Web\ReportController::PRESETS as $k => $label)
        <a class="btn btn-sm {{ $preset === $k ? '' : 'btn-secondary' }}" href="{{ route('reports.usage', ['preset' => $k]) }}">{{ $label }}</a>
    @endforeach
    <form method="GET" action="{{ route('reports.usage') }}" class="inline-form" style="margin-left:auto">
        <label for="from" class="small muted">Từ</label><input id="from" type="date" name="from" value="{{ $report['from']->toDateString() }}">
        <label for="to" class="small muted">đến</label><input id="to" type="date" name="to" value="{{ $report['to']->toDateString() }}">
        <button class="btn btn-sm {{ $preset === 'custom' ? '' : 'btn-secondary' }}">Xem</button>
    </form>
</div>

<div class="grid grid-4">
    <div class="card stat"><div class="label">Tổng chi phí</div><div class="value">{{ $usd($s['cost']) }}</div>
        <div class="small muted">≈ {{ $vnd($s['cost']) }}</div></div>
    <div class="card stat"><div class="label">Tổng token</div><div class="value">{{ $short($s['input_tokens'] + $s['output_tokens']) }}</div>
        <div class="small muted">Vào {{ $num($s['input_tokens']) }} · Ra {{ $num($s['output_tokens']) }}</div></div>
    <div class="card stat"><div class="label">Lần chạy AI</div><div class="value">{{ $num($s['runs']) }}</div>
        <div class="small muted">{{ $s['success_rate'] !== null ? $s['success_rate'].'% thành công' : '—' }} · {{ $s['failed'] }} lỗi</div></div>
    <div class="card stat"><div class="label">Chi phí TB / lần thành công</div><div class="value">{{ $s['avg_cost_per_success'] !== null ? $usd($s['avg_cost_per_success']) : '—' }}</div>
        <div class="small muted">Thời gian TB {{ $s['avg_duration_seconds'] ?? '—' }} giây</div></div>
</div>

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:8px">
        <h2 style="margin:0">Ngân sách AI tháng {{ now()->format('m/Y') }}</h2>
        <span><strong>{{ $usd($b['spent']) }}</strong> / {{ $usd($b['limit']) }} @if($b['percent'] !== null)<span class="muted">({{ $b['percent'] }}%)</span>@endif</span>
    </div>
    <div class="meter {{ $budgetClass }}" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $b['percent'] ?? 0) }}" aria-label="Đã dùng ngân sách tháng">
        <span style="width: {{ min(100, $b['percent'] ?? 0) }}%"></span></div>
    <p class="small muted">
        @if($budgetClass === 'crit') ⛔ Đã hết ngân sách: hệ thống sẽ từ chối các lần chạy AI mới đến hết tháng.
        @elseif($budgetClass === 'warn') ⚠️ Đã dùng trên 80% ngân sách tháng.
        @else Khi chạm 100%, hệ thống tự chặn các lần chạy AI mới. @endif
        Giới hạn: {{ config('ai.max_runs_per_user_per_day') }} lần chạy/người/ngày. Đổi trong <code>.env</code> (<code>AI_MONTHLY_BUDGET_USD</code>).</p>
</div>

<div class="grid grid-2">
    <div class="card chart-card">
        <h2>Chi phí theo ngày (USD)</h2>
        @include('reports._bars', ['points' => $costPoints, 'fmt' => fn ($v) => '$'.rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ','), 'title' => 'Chi phí AI theo ngày'])
    </div>
    <div class="card chart-card">
        <h2>Token theo ngày</h2>
        @include('reports._bars', ['points' => $tokenPoints, 'fmt' => $short, 'title' => 'Số token AI theo ngày'])
    </div>
</div>

@php
    $tables = [
        'by_model' => 'Theo model',
        'by_agent' => 'Theo Agent',
        'by_type' => 'Theo loại công việc',
        'by_user' => 'Theo người yêu cầu',
        'by_campaign' => 'Theo chiến dịch',
    ];
    $total = max($s['cost'], 0.000001);
@endphp
<div class="grid grid-2">
    @foreach($tables as $key => $heading)
        <div class="card table-wrap">
            <h2>{{ $heading }}</h2>
            @if($report[$key]->isEmpty())
                <p class="empty">Chưa có dữ liệu.</p>
            @else
            <table>
                <thead><tr><th>{{ \Illuminate\Support\Str::after($heading, 'Theo ') }}</th><th class="num">Lần chạy</th><th class="num">Token vào</th><th class="num">Token ra</th><th class="num">Chi phí</th><th class="share">Tỷ trọng</th></tr></thead>
                <tbody>
                @foreach($report[$key] as $row)
                    <tr>
                        <td>{{ $row['name'] }}@if($row['failed'])<div class="small muted">{{ $row['failed'] }} lỗi</div>@endif</td>
                        <td class="num">{{ $num($row['runs']) }}</td>
                        <td class="num">{{ $num($row['input_tokens']) }}</td>
                        <td class="num">{{ $num($row['output_tokens']) }}</td>
                        <td class="num"><strong>{{ $usd($row['cost']) }}</strong></td>
                        <td class="share"><span class="share-bar"><span style="width: {{ round($row['cost'] / $total * 100, 1) }}%"></span></span>
                            <span class="small muted">{{ round($row['cost'] / $total * 100) }}%</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </div>
    @endforeach

    <div class="card table-wrap">
        <h2>10 lần chạy tốn nhất</h2>
        @if($report['top_runs']->isEmpty())
            <p class="empty">Chưa có lần chạy nào phát sinh chi phí.</p>
        @else
        <table>
            <thead><tr><th>Lần chạy</th><th>Model</th><th class="num">Token</th><th class="num">Chi phí</th></tr></thead>
            <tbody>
            @foreach($report['top_runs'] as $r)
                <tr>
                    <td><a href="{{ route('ai.runs.show', $r) }}">{{ $r->typeLabel() }}</a>
                        <div class="small muted">{{ \Illuminate\Support\Str::limit($r->plan?->title ?? $r->videoProject?->title ?? '', 40) }} · {{ $r->created_at->format('d/m H:i') }}</div></td>
                    <td><code>{{ $r->model }}</code></td>
                    <td class="num">{{ $num($r->input_tokens + $r->output_tokens) }}</td>
                    <td class="num"><strong>{{ $usd($r->estimated_cost) }}</strong></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>

<details class="card">
    <summary><strong>Bảng số liệu theo ngày</strong></summary>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Ngày</th><th class="num">Lần chạy</th><th class="num">Token vào</th><th class="num">Token ra</th><th class="num">Chi phí (USD)</th><th class="num">≈ VND</th></tr></thead>
        <tbody>
        @foreach(array_reverse($days) as $d)
            <tr><td>{{ \Illuminate\Support\Carbon::parse($d['date'])->format('d/m/Y') }}</td><td class="num">{{ $d['runs'] }}</td>
                <td class="num">{{ $num($d['input_tokens']) }}</td><td class="num">{{ $num($d['output_tokens']) }}</td>
                <td class="num">{{ $usd($d['cost']) }}</td><td class="num">{{ $vnd($d['cost']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
    </div>
</details>

<p class="small muted">Bảng giá (USD / 1 triệu token):
    @foreach(config('ai.pricing') as $model => $p) <code>{{ $model }}</code> vào ${{ $p['input'] }} · ra ${{ $p['output'] }}@if(! $loop->last);@endif @endforeach.
    Quy đổi VND theo tỷ giá cấu hình {{ number_format($rate, 0, ',', '.') }} ₫/USD (<code>AI_USD_VND_RATE</code>) — chỉ để tham khảo.</p>
@endsection
