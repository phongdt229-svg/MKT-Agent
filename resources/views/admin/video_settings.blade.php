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

<div class="card">
    <h2>Nơi lưu file video</h2>
    @if($c = $storage['check'])
        <div class="alert {{ $c['ok'] ? 'alert-success' : 'alert-error' }}">{{ $c['ok'] ? '✅' : '⚠️' }} {{ $c['message'] }}</div>
    @endif
    <table>
        <tr><th>Đang lưu tại</th><td>
            @if($storage['cloud'])
                <strong>☁️ Kho đám mây</strong> (<code>{{ $storage['disk'] }}</code>) · bucket <code>{{ $storage['bucket'] ?: '(chưa đặt)' }}</code>
                <div class="small muted">Link công khai: {{ $storage['public_url'] ?: 'chưa đặt R2_PUBLIC_URL — trình duyệt và Facebook sẽ không mở được video' }}</div>
            @else
                <strong>💽 Ổ cứng server</strong> (<code>storage/app/public</code>)
                <div class="small muted">Mỗi video 2 phút 720p khoảng 40–45 MB. Server ít dung lượng thì chuyển sang Cloudflare R2.</div>
            @endif
        </td></tr>
        <tr><th>Tự xóa video cũ</th><td>
            @if(config('studio.retention_days') > 0)
                Chỉ giữ file video <strong>{{ config('studio.retention_days') }} ngày gần nhất</strong>, file cũ hơn tự xóa lúc 3:30 sáng mỗi ngày.
            @else
                Đang tắt (VIDEO_RETENTION_DAYS=0)
            @endif
            <div class="small muted">Kịch bản, caption, số liệu vẫn giữ. Không xóa video đang làm phim, chờ duyệt, đã hẹn giờ hoặc chờ đăng tay. Đổi số ngày bằng VIDEO_RETENTION_DAYS trong .env (tối đa {{ config('studio.retention_max_days') }}, 0 = tắt).</div>
            <form method="POST" action="{{ route('admin.video_settings.prune') }}" style="margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                @csrf
                <label class="small" for="pruneDays">Xóa file video cũ hơn</label>
                <input id="pruneDays" type="number" name="days" min="1" max="{{ config('studio.retention_max_days') }}" value="{{ old('days', config('studio.retention_days') ?: config('studio.retention_max_days')) }}" style="width:80px" required>
                <span class="small">ngày</span>
                <button class="btn btn-secondary btn-sm" name="mode" value="preview">👁️ Xem trước</button>
                <button class="btn btn-danger btn-sm" name="mode" value="delete"
                    onclick="return confirm('Xóa vĩnh viễn file video cũ hơn ' + document.getElementById('pruneDays').value + ' ngày trên kho lưu trữ? Không khôi phục được.')">🗑️ Xóa ngay</button>
            </form>
            @error('days')
                <div class="small" style="color:#b91c1c">{{ $message }}</div>
            @enderror
            @if($pr = session('prune_result'))
                <div class="alert {{ $pr['preview'] ? 'alert-info' : 'alert-success' }}" style="margin-top:10px">
                    <strong>{{ $pr['preview'] ? '👁️ Xem trước' : '🗑️ Đã chạy xóa' }} (cũ hơn {{ $pr['days'] }} ngày):</strong> {{ \Illuminate\Support\Arr::last($pr['lines']) }}
                    @if(count($pr['lines']) > 1)
                        <ul class="small" style="margin:6px 0 0 18px">
                            @foreach(array_slice($pr['lines'], 0, -1) as $line)
                                <li>{{ $line }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        </td></tr>
        @if($u = $storage['usage'])
            <tr><th>Dung lượng R2</th><td>
                @if(isset($u['error']))
                    <span class="small" style="color:#b91c1c">⚠️ Không đọc được dung lượng: {{ $u['error'] }}</span>
                @else
                    @php $pct = min(100, $u['percent']); $color = $u['percent'] >= 90 ? '#dc2626' : ($u['percent'] >= 80 ? '#d97706' : '#16a34a'); @endphp
                    <strong>{{ \App\Support\CloudUsage::human($u['bytes']) }}</strong> / {{ rtrim(rtrim(number_format($u['free_gb'], 1, ',', '.'), '0'), ',') }} GB miễn phí ({{ number_format($u['percent'], 1, ',', '.') }}%) · {{ number_format($u['files']) }} file
                    <div style="height:8px;background:#e5e7eb;border-radius:4px;margin:6px 0;max-width:420px" role="progressbar" aria-valuenow="{{ $u['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Dung lượng R2 đã dùng">
                        <div style="height:8px;width:{{ $pct }}%;background:{{ $color }};border-radius:4px"></div>
                    </div>
                    <div class="small muted">Video {{ \App\Support\CloudUsage::human($u['groups']['studio']) }} · Thư viện file {{ \App\Support\CloudUsage::human($u['groups']['media']) }}@if($u['groups']['other']) · khác {{ \App\Support\CloudUsage::human($u['groups']['other']) }}@endif
                        · cập nhật {{ \Illuminate\Support\Carbon::parse($u['checked_at'])->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m') }}
                        · <a href="{{ route('admin.video_settings', ['refresh_usage' => 1]) }}">Làm mới</a></div>
                    @if($u['percent'] >= 80)
                        <div class="alert alert-error small" style="margin-top:6px">⚠️ Đã dùng {{ number_format($u['percent'], 0) }}% hạn mức miễn phí. Phần vượt Cloudflare tính khoảng $0,015/GB/tháng; có thể giảm số ngày giữ video hoặc bấm "Xóa ngay".</div>
                    @endif
                @endif
            </td></tr>
        @endif
        <tr><th>Thư viện file</th><td>
            @if($storage['media_cloud'])
                <strong>☁️ R2, riêng tư</strong> (<code>{{ $storage['media_disk'] }}</code>): chỉ mở được qua app, mỗi lần cấp link tạm 10 phút.
            @else
                <strong>💽 Ổ cứng server</strong> (<code>storage/app/private</code>). Đặt MEDIA_DISK=r2_media trong .env để lưu lên R2.
            @endif
        </td></tr>
        <tr><th>Trên ổ cứng server</th><td>Video {{ number_format($storage['local_mb'], 1, ',', '.') }} MB · Thư viện file {{ number_format($storage['media_local_mb'], 1, ',', '.') }} MB</td></tr>
    </table>
    <form method="POST" action="{{ route('admin.video_settings.storage_test') }}" style="margin-top:10px">
        @csrf
        <button class="btn btn-secondary">🔌 Kiểm tra kết nối kho lưu trữ</button>
    </form>
    <details style="margin-top:12px">
        <summary><strong>Cách chuyển sang Cloudflare R2</strong></summary>
        <ol class="small" style="margin:8px 0 0;padding-left:18px">
            <li>Tạo bucket trên Cloudflare R2, bật <em>Public access</em> (r2.dev hoặc domain riêng).</li>
            <li>Tạo API token R2 (quyền Object Read &amp; Write cho bucket đó).</li>
            <li>Trong <code>.env</code> trên server: <code>VIDEO_STORAGE_DISK=r2</code>, <code>R2_ACCESS_KEY_ID</code>, <code>R2_SECRET_ACCESS_KEY</code>, <code>R2_BUCKET</code>, <code>R2_ENDPOINT</code>, <code>R2_PUBLIC_URL</code>; chạy <code>php artisan config:cache</code> và <code>php artisan queue:restart</code>.</li>
            <li>Bấm "Kiểm tra kết nối kho lưu trữ" ở trên.</li>
            <li>Chuyển video cũ: <code>php artisan video:move-to-cloud --dry-run</code> (xem trước) → <code>php artisan video:move-to-cloud</code> → kiểm tra video phát được → <code>php artisan video:move-to-cloud --delete-local</code> để xóa bản trên server.</li>
            <li>Thư viện file (ảnh, clip, tài liệu): đặt <code>MEDIA_DISK=r2_media</code> trong .env, rồi chuyển file cũ bằng <code>php artisan media:move-to-cloud --dry-run</code> → <code>php artisan media:move-to-cloud</code> → mở thử vài file → <code>php artisan media:move-to-cloud --delete-local</code>.</li>
        </ol>
        <p class="small muted">Key R2 chỉ đặt trong .env trên server, không nhập trên giao diện. Video mới được lưu trong thư mục có mã khó đoán nên không dò được link video chưa duyệt.</p>
    </details>
</div>
</div>
@endsection
