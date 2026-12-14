@extends('layouts.app')
@section('title', 'Ước tính chi phí')
@section('content')
@php
    $r = $result;
    $usd = fn ($x) => '$'.number_format((float) $x, $x > 0 && $x < 1 ? 4 : 2, ',', '.');
    $vnd = fn ($x) => number_format((float) $x * $rate, 0, ',', '.').' ₫';
    $num = fn ($x) => number_format((int) $x, 0, ',', '.');
    $dur = fn ($sec) => $sec >= 60 ? floor($sec / 60).' phút'.($sec % 60 ? ' '.($sec % 60).' giây' : '') : $sec.' giây';
    $remaining = $budget['remaining'];
@endphp

<div class="page-head">
    <div>
        <h1>🧮 Ước tính chi phí</h1>
        <p class="muted">Nhập số video và thời lượng để xem trước tiền <strong>AI viết kịch bản</strong> (theo token) và <strong>làm phim Gemini</strong> (theo giây). Trang này chỉ tính toán, không gọi AI nên không tốn tiền.</p>
    </div>
    @can('reports.view')<a class="btn btn-secondary" href="{{ route('reports.usage') }}">📊 Chi phí thực tế</a>@endcan
</div>

<form method="GET" action="{{ route('reports.estimate') }}" class="card" id="estimate-form">
    <div class="grid grid-3">
        <div class="field"><label for="videos">Số video</label>
            <input id="videos" type="number" name="videos" min="1" max="1000" value="{{ $input['videos'] }}"></div>
        <div class="field"><label for="seconds">Thời lượng mỗi video (giây)</label>
            <input id="seconds" type="number" name="seconds" min="3" max="600" value="{{ $input['seconds'] }}">
            <div class="hint">{{ $dur($input['seconds']) }} · {{ $r['scenes'] }} cảnh</div></div>
        <div class="field"><label for="resolution">Độ phân giải video</label>
            <select id="resolution" name="resolution">
                @foreach($resolutions as $res)
                    <option value="{{ $res }}" @selected($input['resolution'] === $res)>{{ $res }} — ${{ config('studio.video.gemini.usd_per_second')[$res] }}/giây</option>
                @endforeach
            </select></div>
    </div>
    <details class="more-opts" @if($input['script_runs'] > 1 || $input['render_runs'] > 1 || request()->has('model')) open @endif>
        <summary>Tùy chọn thêm (model viết, số lần làm lại)</summary>
        <div class="grid grid-3">
            <div class="field"><label for="model">Model viết kịch bản</label>
                <select id="model" name="model">
                    @foreach($models as $m)
                        <option value="{{ $m }}" @selected($input['model'] === $m)>{{ $m }}</option>
                    @endforeach
                </select></div>
            <div class="field"><label for="script_runs">Số lần viết kịch bản / video</label>
                <input id="script_runs" type="number" name="script_runs" min="1" max="10" value="{{ $input['script_runs'] }}">
                <div class="hint">1 lần đầu + số lần yêu cầu viết lại</div></div>
            <div class="field"><label for="render_runs">Số lần làm phim / video</label>
                <input id="render_runs" type="number" name="render_runs" min="1" max="5" value="{{ $input['render_runs'] }}">
                <div class="hint">Tăng lên nếu dự tính phải làm lại phim</div></div>
        </div>
    </details>
    <button class="btn">Tính chi phí</button>
</form>

@foreach($r['warnings'] as $w)
    <div class="alert alert-warning">⚠ {{ $w }}</div>
@endforeach
@if($driver !== 'gemini')
    <div class="alert alert-info">Hệ thống đang làm phim bằng <strong>giả lập (Mock)</strong> nên hiện chưa tốn tiền làm phim. Số dưới đây là chi phí khi bật Gemini (<code>VIDEO_PROVIDER=gemini</code>).</div>
@endif

<div class="grid grid-4">
    <div class="card stat"><div class="label">Tổng chi phí ({{ $r['videos'] }} video)</div><div class="value">{{ $usd($r['total']) }}</div>
        <div class="small muted">≈ {{ $vnd($r['total']) }}</div></div>
    <div class="card stat"><div class="label">📝 Viết kịch bản</div><div class="value">{{ $usd($r['script_total']) }}</div>
        <div class="small muted">≈ {{ $vnd($r['script_total']) }} · {{ $num($r['tokens_total']) }} token</div></div>
    <div class="card stat"><div class="label">🎬 Làm phim</div><div class="value">{{ $usd($r['video_total']) }}</div>
        <div class="small muted">≈ {{ $vnd($r['video_total']) }} · {{ $dur($r['billed_seconds'] * $r['render_runs'] * $r['videos']) }}</div></div>
    <div class="card stat"><div class="label">Mỗi video</div><div class="value">{{ $usd($r['per_video']) }}</div>
        <div class="small muted">≈ {{ $vnd($r['per_video']) }}</div></div>
</div>

<div class="card">
    <h2>Chi tiết cách tính</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Hạng mục</th><th>Cách tính</th><th class="num">1 video</th><th class="num">{{ $r['videos'] }} video</th></tr></thead>
        <tbody>
            <tr>
                <td>📝 Viết kịch bản<br><span class="small muted">{{ $r['model'] }}</span></td>
                <td class="small">≈ {{ $num($r['input_tokens']) }} token vào + {{ $num($r['output_tokens']) }} token ra mỗi lần ({{ $r['scenes'] }} cảnh) = {{ $usd($r['script_once']) }}
                    × {{ $r['script_runs'] }} lần</td>
                <td class="num">{{ $usd($r['script_per_video']) }}</td>
                <td class="num">{{ $usd($r['script_total']) }}</td>
            </tr>
            <tr>
                <td>🎬 Làm phim Gemini<br><span class="small muted">{{ config('studio.video.gemini.model') }} · {{ $r['resolution'] }}</span></td>
                <td class="small">{{ $r['billed_seconds'] }} giây × ${{ $r['rate'] }}/giây = {{ $usd($r['render_once']) }} × {{ $r['render_runs'] }} lần</td>
                <td class="num">{{ $usd($r['video_per_video']) }}</td>
                <td class="num">{{ $usd($r['video_total']) }}</td>
            </tr>
            <tr>
                <td><strong>Tổng</strong></td><td></td>
                <td class="num"><strong>{{ $usd($r['per_video']) }}</strong></td>
                <td class="num"><strong>{{ $usd($r['total']) }}</strong><br><span class="small muted">≈ {{ $vnd($r['total']) }}</span></td>
            </tr>
        </tbody>
    </table></div>
    @if($r['billed_seconds'] !== $r['seconds'])
        <p class="small muted">Gemini tính tiền tối thiểu 3 giây mỗi cảnh, tối đa 15 giây mỗi cảnh, nên thời lượng tính tiền là {{ $r['billed_seconds'] }} giây.</p>
    @endif
</div>

<div class="card">
    <h2>Ước tính so với thực tế</h2>
    <ul class="small" style="margin:0;padding-left:18px">
        <li>Token viết kịch bản:
            @if($r['calibrated_runs'] > 0)
                đang dùng <strong>số đo thật</strong> từ {{ $r['calibrated_runs'] }} lần {{ $r['model'] }} viết kịch bản trong 90 ngày
                (≈ {{ $num($r['input_tokens']) }} token vào, {{ $num($r['per_scene_tokens']) }} token ra mỗi cảnh).
            @else
                chưa đủ {{ \App\Support\CostEstimator::MIN_CALIBRATION_RUNS }} lần {{ $r['model'] }} viết thật trong 90 ngày nên đang dùng số mặc định
                ({{ $num(\App\Support\CostEstimator::INPUT_TOKENS_BASE) }} token vào, {{ \App\Support\CostEstimator::OUTPUT_TOKENS_PER_SCENE }} token ra mỗi cảnh). Ước tính sẽ tự sát hơn khi có thêm dữ liệu.
            @endif</li>
        <li>Làm phim:
            @if($actualRates)
                 90 ngày qua đã làm
                @foreach($actualRates as $res => $a)
                    {{ $res }} {{ $dur($a['seconds']) }} ({{ $a['clips'] }} cảnh, {{ $usd($a['cost']) }}){{ $loop->last ? '.' : ',' }}
                @endforeach
            @else
                chưa làm phim Gemini lần nào trong 90 ngày.
            @endif
            Tiền làm phim được tính theo bảng giá cấu hình, nên thỉnh thoảng hãy đối chiếu với hóa đơn thật trong Google AI Studio (Billing) và sửa <code>usd_per_second</code> trong <code>config/studio.php</code> nếu lệch.</li>
    </ul>
</div>

@if($budget['limit'] > 0)
    <div class="card">
        <h2>So với ngân sách tháng này</h2>
        <p>Ngân sách {{ $usd($budget['limit']) }} · đã dùng {{ $usd($budget['spent']) }} · còn lại <strong>{{ $usd($remaining) }}</strong>.</p>
        @if($r['total'] > $remaining)
            <div class="alert alert-error" style="margin-bottom:0">Kế hoạch này ({{ $usd($r['total']) }}) <strong>vượt</strong> phần ngân sách còn lại. Với mức hiện tại chỉ làm được khoảng <strong>{{ $r['per_video'] > 0 ? (int) floor($remaining / $r['per_video']) : 0 }} video</strong>; hệ thống sẽ chặn khi hết ngân sách.</div>
        @else
            <div class="alert alert-success" style="margin-bottom:0">Đủ ngân sách: sau kế hoạch này còn khoảng {{ $usd($remaining - $r['total']) }}.</div>
        @endif
    </div>
@endif

<p class="small muted">Đây là số <strong>ước tính</strong>. Giá lấy từ <code>config/ai.php</code> và <code>config/studio.php</code>, cần đối chiếu định kỳ với bảng giá Google. Tỷ giá 1 USD = {{ $num($rate) }} ₫. Chi phí thật của từng video xem ở trang Token &amp; chi phí.</p>

<script>
document.querySelectorAll('#estimate-form select').forEach((el) => el.addEventListener('change', () => el.form.requestSubmit()));
</script>
@endsection
