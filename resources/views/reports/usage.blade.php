@extends('layouts.app')
@section('title', 'Token & chi phí AI')
@section('content')
@php
    $s = $report['summary'];
    $v = $report['video'];
    $b = $report['budget'];
    $group = $report['group'];
    $groupName = mb_strtolower(\App\Support\UsageReport::GROUPS[$group]);
    $usd = fn ($x) => '$'.number_format((float) $x, $x > 0 && $x < 1 ? 4 : 2, ',', '.');
    $vnd = fn ($x) => number_format((float) $x * $rate, 0, ',', '.').' ₫';
    $num = fn ($x) => number_format((int) $x, 0, ',', '.');
    $short = fn ($x) => $x >= 1_000_000 ? rtrim(rtrim(number_format($x / 1_000_000, 1, ',', '.'), '0'), ',').'M' : ($x >= 1000 ? rtrim(rtrim(number_format($x / 1000, 1, ',', '.'), '0'), ',').'K' : (string) (int) $x);
    $dur = fn ($sec) => $sec >= 3600 ? floor($sec / 3600).' giờ '.floor($sec % 3600 / 60).' phút' : ($sec >= 60 ? floor($sec / 60).' phút '.($sec % 60).' giây' : $sec.' giây');
    $sec = fn ($x) => match (true) {
        $x === null => '—',
        $x < 0.1 => '< 0,1 giây',
        $x >= 60 => floor($x / 60).' phút '.round(fmod($x, 60)).' giây',
        default => rtrim(rtrim(number_format($x, 1, ',', '.'), '0'), ',').' giây',
    };
    $series = $report['series'];
    $cats = $report['categories'];
    $costPoints = array_map(fn ($d) => [
        'label' => $d['label'],
        'value' => $d['cost'],
        'parts' => array_values(array_map(fn ($k) => ['v' => $d['cat'][$k], 'c' => 'cat-'.$k], array_keys($cats))),
        'tip' => $d['title'].' — tổng '.$usd($d['cost']).' ('.implode(' · ', array_map(fn ($k) => $cats[$k]['name'].' '.$usd($d['cat'][$k]), array_keys($cats))).')',
    ], $series);
    $catTotal = max($report['total_cost'], 0.000001);
    $tokenPoints = array_map(fn ($d) => [
        'label' => $d['label'],
        'value' => $d['input_tokens'] + $d['output_tokens'],
        'tip' => $d['title'].' — '.$num($d['input_tokens'] + $d['output_tokens']).' token · '.$d['runs'].' lần chạy',
    ], $series);
    $videoPoints = array_map(fn ($d) => [
        'label' => $d['label'],
        'value' => $d['video_seconds'],
        'tip' => $d['title'].' — '.$dur($d['video_seconds']).' video · '.$d['video_clips'].' cảnh · '.$usd($d['video_cost']),
    ], $series);
    $range = ['from' => $report['from']->toDateString(), 'to' => $report['to']->toDateString()];
    $query = request()->only(['preset', 'from', 'to']);
    $budgetClass = ['exceeded' => 'crit', 'warning' => 'warn'][$budget['level']] ?? '';
@endphp

<div class="page-head">
    <div>
        <h1>📊 Token & chi phí AI</h1>
        <p class="muted">Từ {{ $report['from']->format('d/m/Y') }} đến {{ $report['to']->format('d/m/Y') }} · gồm chi phí <strong>AI viết</strong> (theo token) và <strong>làm phim AI</strong> (theo giây video).</p>
    </div>
    <div style="display:flex;gap:8px"><a class="btn btn-secondary" href="{{ route('reports.agent_costs', $query) }}">💰 Chi phí theo Agent</a>
    <a class="btn btn-secondary" href="{{ route('reports.estimate') }}">🧮 Ước tính chi phí</a>
    <a class="btn btn-secondary" href="{{ route('reports.usage.export', $query) }}">⬇ Xuất CSV</a></div>
</div>

<div class="card filters" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
    @foreach(\App\Http\Controllers\Web\ReportController::PRESETS as $k => $label)
        <a class="btn btn-sm {{ $preset === $k ? '' : 'btn-secondary' }}" href="{{ route('reports.usage', ['preset' => $k]) }}">{{ $label }}</a>
    @endforeach
    <form method="GET" action="{{ route('reports.usage') }}" class="inline-form" style="margin-left:auto">
        <label for="from" class="small muted">Từ</label><input id="from" type="date" name="from" value="{{ $report['from']->toDateString() }}">
        <label for="to" class="small muted">đến</label><input id="to" type="date" name="to" value="{{ $report['to']->toDateString() }}">
        <input type="hidden" name="group" value="{{ $group }}">
        <button class="btn btn-sm {{ $preset === 'custom' ? '' : 'btn-secondary' }}">Xem</button>
    </form>
</div>

<div class="grid grid-4">
    <div class="card stat"><div class="label">Tổng chi phí</div><div class="value">{{ $usd($report['total_cost']) }}</div>
        <div class="small muted">≈ {{ $vnd($report['total_cost']) }}</div></div>
    <div class="card stat"><div class="label">AI viết (token)</div><div class="value">{{ $usd($s['cost']) }}</div>
        <div class="small muted">{{ $short($s['input_tokens'] + $s['output_tokens']) }} token · {{ $num($s['runs']) }} lần chạy{{ $s['success_rate'] !== null ? ' · '.$s['success_rate'].'% thành công' : '' }}{{ $s['avg_duration_seconds'] !== null ? ' · TB '.$sec($s['avg_duration_seconds']).'/lần' : '' }}</div></div>
    <div class="card stat"><div class="label">🎬 Làm phim AI</div><div class="value">{{ $usd($v['cost']) }}</div>
        <div class="small muted">{{ $dur($v['seconds']) }} video · {{ $num($v['clips']) }} cảnh · {{ $v['videos'] }} video</div></div>
    <div class="card stat"><div class="label">Chi phí TB / video</div><div class="value">{{ $v['videos'] ? $usd($v['cost'] / $v['videos']) : '—' }}</div>
        <div class="small muted">{{ $v['seconds'] ? $usd($v['cost'] / $v['seconds']).' / giây video' : 'Chưa làm phim bằng AI thật' }}</div></div>
</div>

<h2 style="margin:6px 0 10px">Chi phí theo hạng mục</h2>
<div class="cat-grid">
    @foreach($cats as $k => $c)
        <div class="card cat-card cat-{{ $k }}">
            <div class="cat-head"><span class="cat-name">{{ $c['name'] }}</span><span class="cat-icon" aria-hidden="true">{{ $c['icon'] }}</span></div>
            <div class="value">{{ $usd($c['cost']) }}</div>
            <div class="small muted">≈ {{ $vnd($c['cost']) }}</div>
            <div style="margin:8px 0 6px"><span class="share-bar" style="width:100%"><span style="width: {{ round($c['cost'] / $catTotal * 100, 1) }}%"></span></span></div>
            <div class="small muted">
                {{ round($c['cost'] / $catTotal * 100) }}% tổng ·
                @if($k === 'video')
                    {{ $num($c['count']) }} cảnh · {{ $c['seconds'] ? $dur($c['seconds']) : '0 giây' }}
                @else
                    {{ $num($c['count']) }} lần · {{ $short($c['input_tokens'] + $c['output_tokens']) }} token
                    (vào {{ $short($c['input_tokens']) }} / ra {{ $short($c['output_tokens']) }})
                @endif
            </div>
            @if($c['failed'])
                <div class="small" style="margin-top:4px;color:var(--warning)">{{ $c['failed'] }} lần lỗi/hủy @if($c['wasted'] > 0)— vẫn tốn {{ $usd($c['wasted']) }}@endif</div>
            @endif
        </div>
    @endforeach
</div>

<div class="card" id="budget">
    <div style="display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:8px">
        <h2 style="margin:0">💰 Ngân sách AI tháng {{ now()->format('m/Y') }} <span class="small muted" style="font-weight:400">(viết chữ + làm video)</span></h2>
        <span><strong>{{ $usd($budget['spent']) }}</strong> / {{ $budget['limit'] > 0 ? $usd($budget['limit']) : 'không giới hạn' }} @if($budget['percent'] !== null)<span class="muted">({{ $budget['percent'] }}%)</span>@endif</span>
    </div>
    <div class="meter {{ $budgetClass }}" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $budget['percent'] ?? 0) }}" aria-label="Đã dùng ngân sách tháng">
        <span style="width: {{ min(100, $budget['percent'] ?? 0) }}%"></span></div>
    <p class="small muted">
        Viết chữ (kế hoạch, kịch bản, nhiệm vụ): <strong>{{ $usd($budget['text']) }}</strong> · Làm phim: <strong>{{ $usd($budget['video']) }}</strong>
        @if($budget['remaining'] !== null) · Còn lại: <strong>{{ $usd($budget['remaining']) }}</strong> ≈ {{ $vnd($budget['remaining']) }}@endif
        <br>
        @if($budgetClass === 'crit') ⛔ Đã hết ngân sách: mọi yêu cầu AI mới (lập kế hoạch, viết kịch bản, làm phim) đang bị chặn tới khi nâng hạn mức hoặc sang tháng mới.
        @elseif($budgetClass === 'warn') ⚠️ Đã dùng trên {{ $budget['alert_percent'] }}% ngân sách tháng.
        @else Hệ thống chặn trước khi làm phim nếu chi phí ước tính vượt phần còn lại, và báo Admin/Manager khi đạt {{ $budget['alert_percent'] }}% và 100%. @endif
        Giới hạn khác: {{ config('ai.max_runs_per_user_per_day') }} lần chạy/người/ngày · tối đa ${{ number_format((float) config('studio.video.gemini.max_usd_per_video'), 2) }}/video (<code>GEMINI_VIDEO_MAX_USD</code>).</p>
    @can('users.manage')
        <form method="POST" action="{{ route('admin.budget') }}" class="inline-form" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;border-top:1px solid var(--border);padding-top:12px">
            @csrf @method('PUT')
            <div class="field" style="margin:0"><label for="ai_monthly_budget_usd">Hạn mức / tháng (USD)</label>
                <input id="ai_monthly_budget_usd" type="number" name="ai_monthly_budget_usd" min="0" step="1" style="width:140px"
                       value="{{ old('ai_monthly_budget_usd', $org->ai_monthly_budget_usd !== null ? (float) $org->ai_monthly_budget_usd : '') }}" placeholder="{{ (float) config('ai.monthly_budget_usd') }} (mặc định)">
            </div>
            <div class="field" style="margin:0"><label for="budget_alert_percent">Cảnh báo khi đạt (%)</label>
                <input id="budget_alert_percent" type="number" name="budget_alert_percent" min="10" max="99" style="width:110px" value="{{ old('budget_alert_percent', $org->budget_alert_percent ?? 80) }}">
            </div>
            <button class="btn btn-sm">Lưu ngân sách</button>
            <span class="small muted">Để trống = dùng mặc định trong <code>.env</code> (<code>AI_MONTHLY_BUDGET_USD</code>); nhập 0 = không giới hạn.</span>
        </form>
    @endcan
</div>

<div class="card" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
    <strong>Xem theo:</strong>
    <nav class="seg" aria-label="Xem theo kỳ">
        @foreach(\App\Support\UsageReport::GROUPS as $g => $label)
            <a href="{{ route('reports.usage', $range + ['group' => $g]) }}" class="{{ $group === $g ? 'on' : '' }}" @if($group === $g) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if(request('group') === 'day' && $group === 'month')<span class="small muted">Khoảng thời gian dài hơn 92 ngày nên được gộp theo tháng.</span>@endif
</div>

<div class="card chart-card">
    <h2>Chi phí theo {{ $groupName }} (USD)</h2>
    <div class="legend">@foreach($cats as $k => $c)<span><i class="cat-{{ $k }}"></i>{{ $c['name'] }}</span>@endforeach</div>
    @include('reports._bars', ['points' => $costPoints, 'fmt' => fn ($x) => '$'.rtrim(rtrim(number_format($x, 3, ',', '.'), '0'), ','), 'title' => 'Chi phí AI theo '.$groupName])
</div>
<div class="grid grid-2">
    <div class="card chart-card">
        <h2>Token theo {{ $groupName }}</h2>
        @include('reports._bars', ['points' => $tokenPoints, 'fmt' => $short, 'title' => 'Số token AI theo '.$groupName])
    </div>
    <div class="card chart-card">
        <h2>Thời lượng video AI theo {{ $groupName }} (giây)</h2>
        @include('reports._bars', ['points' => $videoPoints, 'fmt' => $short, 'title' => 'Số giây video AI theo '.$groupName])
    </div>
</div>

<div class="card table-wrap">
    <h2>Bảng chi phí theo {{ $groupName }}</h2>
    <table>
        <thead><tr><th>{{ \App\Support\UsageReport::GROUPS[$group] }}</th><th class="num">Token</th>
            @foreach($cats as $c)<th class="num">{{ $c['icon'] }} {{ $c['name'] }}</th>@endforeach
            <th class="num">Tổng (USD)</th><th class="num">≈ VND</th></tr></thead>
        <tbody>
        @foreach(array_reverse($series) as $d)
            <tr><td>{{ $d['title'] }}</td>
                <td class="num">{{ $num($d['input_tokens'] + $d['output_tokens']) }}</td>
                @foreach($cats as $k => $c)<td class="num">{{ $d['cat'][$k] > 0 ? $usd($d['cat'][$k]) : '—' }}</td>@endforeach
                <td class="num"><strong>{{ $usd($d['cost']) }}</strong></td><td class="num">{{ $vnd($d['cost']) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr class="total"><td>Tổng</td><td class="num">{{ $num($s['input_tokens'] + $s['output_tokens']) }}</td>
            @foreach($cats as $c)<td class="num">{{ $usd($c['cost']) }}</td>@endforeach
            <td class="num">{{ $usd($report['total_cost']) }}</td><td class="num">{{ $vnd($report['total_cost']) }}</td></tr></tfoot>
    </table>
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
    $vtotal = max($v['cost'], 0.000001);
@endphp

<h2 style="margin:24px 0 8px">🎬 Chi phí làm phim AI</h2>
<div class="grid grid-2">
    <div class="card table-wrap">
        <h2>Chi phí trọn gói theo video <span class="small muted">(kịch bản + làm phim)</span></h2>
        @if($report['video_full_cost']->isEmpty())
            <p class="empty">Chưa có video nào phát sinh chi phí trong khoảng thời gian này.</p>
        @else
        <table>
            <thead><tr><th>Video</th><th class="num">📝 Kịch bản</th><th class="num">🎬 Làm phim</th><th class="num">Tổng</th></tr></thead>
            <tbody>
            @foreach($report['video_full_cost'] as $row)
                <tr>
                    <td>@if($row['project'])<a href="{{ route('studio.show', $row['project']) }}">{{ \Illuminate\Support\Str::limit($row['name'], 40) }}</a>@else{{ $row['name'] }}@endif</td>
                    <td class="num">{{ $usd($row['script_cost']) }}<div class="small muted">{{ $row['script_runs'] }} lần · {{ $short($row['script_tokens']) }} token</div></td>
                    <td class="num">{{ $usd($row['video_cost']) }}<div class="small muted">{{ $row['clips'] }} cảnh · {{ $row['seconds'] ? $dur($row['seconds']) : '—' }}</div></td>
                    <td class="num"><strong>{{ $usd($row['total']) }}</strong><div class="small muted">{{ $vnd($row['total']) }}</div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
    <div class="card table-wrap">
        <h2>Theo model & độ phân giải</h2>
        @if($report['video_by_model']->isEmpty())
            <p class="empty">Chưa có dữ liệu.</p>
        @else
        <table>
            <thead><tr><th>Model</th><th class="num">Cảnh</th><th class="num">Thời lượng</th><th class="num">Chi phí</th><th class="num">USD/giây</th></tr></thead>
            <tbody>
            @foreach($report['video_by_model'] as $row)
                <tr><td><code>{{ $row['name'] }}</code></td><td class="num">{{ $row['clips'] }}</td><td class="num">{{ $dur($row['seconds']) }}</td>
                    <td class="num"><strong>{{ $usd($row['cost']) }}</strong></td><td class="num">{{ $row['seconds'] ? $usd($row['cost'] / $row['seconds']) : '—' }}</td></tr>
            @endforeach
            </tbody>
        </table>
        @endif
        <p class="small muted">Giá làm phim là <strong>ước tính</strong> theo <code>config/studio.php</code> (USD/giây):
            @foreach(config('studio.video.gemini.usd_per_second') as $res => $p) {{ $res }} ${{ $p }}@if(! $loop->last) ·@endif @endforeach.
            Đối chiếu hóa đơn thật trên Google AI Studio.</p>
    </div>
</div>

<h2 style="margin:24px 0 8px">✍️ Chi phí AI viết (token)</h2>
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

<h2 style="margin:24px 0 8px">⏱ Hiệu năng AI <span class="small muted">(thời gian phản hồi & tỷ lệ thành công)</span></h2>
<div>
    @foreach(['by_provider' => 'Theo Provider · model', 'by_agent' => 'Theo Agent'] as $key => $heading)
        <div class="card table-wrap">
            <h2>{{ $heading }}</h2>
            @if($report['performance'][$key]->isEmpty())
                <p class="empty">Chưa có dữ liệu.</p>
            @else
            <table>
                <thead><tr><th>{{ \Illuminate\Support\Str::after($heading, 'Theo ') }}</th><th class="num">Lần chạy</th><th class="num">Thành công</th>
                    <th class="num" title="Thời gian trung bình từ lúc bắt đầu gọi AI tới khi xong">TB / lần</th>
                    <th class="num" title="95% số lần chạy xong trong khoảng thời gian này">95% xong trong</th><th class="num">Chậm nhất</th></tr></thead>
                <tbody>
                @foreach($report['performance'][$key] as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ $num($row['runs']) }}</td>
                        <td class="num">
                            @if($row['success_rate'] === null)
                                —
                            @else
                                <span class="{{ $row['success_rate'] < 80 ? 'badge badge-red' : '' }}">{{ $row['success_rate'] }}%</span>
                            @endif
                            @if($row['failed'])
                                <div class="small muted">{{ $row['failed'] }} lỗi</div>
                            @endif
                        </td>
                        <td class="num"><strong>{{ $sec($row['avg_seconds']) }}</strong></td>
                        <td class="num">{{ $sec($row['p95_seconds']) }}</td>
                        <td class="num">{{ $sec($row['max_seconds']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </div>
    @endforeach
</div>
<p class="small muted">Tính từ lúc AI Run bắt đầu gọi Provider tới khi xong (gồm cả thời gian thử lại / chuyển model dự phòng). Lần chạy đang chờ trong hàng đợi chưa được tính. Tỷ lệ thành công dưới 80% được tô đỏ.</p>

<p class="small muted">Bảng giá AI viết (USD / 1 triệu token):
    @foreach(config('ai.pricing') as $model => $p) <code>{{ $model }}</code> vào ${{ $p['input'] }} · ra ${{ $p['output'] }}@if(! $loop->last);@endif @endforeach.
    Quy đổi VND theo tỷ giá cấu hình {{ number_format($rate, 0, ',', '.') }} ₫/USD (<code>AI_USD_VND_RATE</code>) — chỉ để tham khảo.</p>
@endsection
