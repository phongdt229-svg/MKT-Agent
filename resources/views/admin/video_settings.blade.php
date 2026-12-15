@extends('layouts.app')
@section('title', 'Cấu hình làm phim')
@section('content')
@php $source = $org->videoApiKeySource(); @endphp
<div class="page-head">
    <div>
        <h1>🎬 Cấu hình làm phim</h1>
        <p class="muted">API key Google Gemini dùng để làm phim. Key nhập ở đây được <strong>ưu tiên</strong>; để trống thì app dùng <code>GEMINI_API_KEY</code> trong file <code>.env</code>. Key được mã hóa và chỉ hiện 4 ký tự cuối.</p>
    </div>
</div>

<div class="grid grid-2">
<div class="card">
    <h2>API key làm phim</h2>
    <p>Đang dùng:
        @if($source === 'organization')
            <span class="badge badge-green">Key nhập trên giao diện ••••{{ $org->video_api_key_last4 }}</span>
        @elseif($source === 'env')
            <span class="badge badge-blue">GEMINI_API_KEY trong .env</span>
        @else
            <span class="badge">Chưa có key</span>
        @endif
    </p>
    @if($org->video_api_key_checked_at)
        <p class="small {{ $org->video_api_key_check_status === 'ok' ? '' : 'muted' }}">
            {{ $org->video_api_key_check_status === 'ok' ? '✅' : '⚠️' }} {{ $org->video_api_key_check_message }}
            <span class="muted">· kiểm tra {{ $org->video_api_key_checked_at->diffForHumans() }}</span></p>
    @endif

    <form method="POST" action="{{ route('admin.video_settings.update') }}">
        @csrf @method('PUT')
        <div class="field"><label for="video_api_key">{{ $org->video_api_key ? 'Đổi API key' : 'Nhập API key' }}</label>
            <input id="video_api_key" type="password" name="video_api_key" autocomplete="new-password" maxlength="300" required
                placeholder="{{ $org->video_api_key ? 'Đã lưu ••••'.$org->video_api_key_last4.' — nhập key mới để thay' : 'Dán API key từ Google AI Studio' }}">
            <div class="hint">Lấy key tại Google AI Studio → API keys. Làm phim cần gói trả phí.</div></div>
        <button class="btn">💾 Lưu key</button>
    </form>

    <div class="actions" style="margin-top:12px">
        @if($source)
            <form method="POST" action="{{ route('admin.video_settings.test') }}">@csrf <button class="btn btn-secondary">🔌 Kiểm tra key</button></form>
        @endif
        @if($org->video_api_key)
            <form method="POST" action="{{ route('admin.video_settings.update') }}" onsubmit="return confirm('Xóa key riêng và dùng lại key trong .env?')">
                @csrf @method('PUT') <input type="hidden" name="clear" value="1">
                <button class="btn btn-danger">Xóa key, dùng .env</button></form>
        @endif
    </div>
    <p class="small muted" style="margin-top:10px">Kiểm tra key chỉ đọc danh sách model của Gemini, không tạo video nên không tốn tiền.</p>
</div>

<div class="card">
    <h2>Thông số hiện tại</h2>
    <table>
        <tr><th>Dịch vụ làm phim</th><td>@if($driver === 'gemini')<strong>Gemini</strong> (tốn tiền thật)@else<strong>Giả lập (Mock)</strong>, không tốn tiền @endif <div class="small muted">Đổi bằng <code>VIDEO_PROVIDER</code> trong .env</div></td></tr>
        <tr><th>Model</th><td><code>{{ $cfg['model'] }}</code></td></tr>
        <tr><th>Độ phân giải</th><td>{{ $cfg['resolution'] }} · ${{ $cfg['usd_per_second'][$cfg['resolution']] ?? '?' }}/giây</td></tr>
        <tr><th>Giới hạn mỗi video</th><td>{{ $cfg['max_seconds'] }} giây · ${{ number_format($cfg['max_usd_per_video'], 2) }}</td></tr>
        <tr><th>Key trong .env</th><td>{{ $envKey ? 'Có' : 'Không có' }}</td></tr>
    </table>
    <p class="small muted">AI viết kịch bản / caption dùng key riêng trong <a href="{{ route('providers.index') }}">AI Provider</a>.</p>
</div>
</div>
@endsection
