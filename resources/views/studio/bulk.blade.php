@extends('layouts.app')
@section('title', 'Tạo nhiều video')
@section('content')
@php
    $v = fn ($k, $d = null) => old($k, request($k, $d));
    $usd = fn ($x) => '$'.number_format((float) $x, $x > 0 && $x < 1 ? 4 : 2, ',', '.');
    $vnd = fn ($x) => number_format((float) $x * (float) config('ai.usd_vnd_rate'), 0, ',', '.').' ₫';
@endphp
<div class="page-head">
    <div>
        <h1>🎞️ Tạo nhiều video một lần</h1>
        <p class="muted">Mỗi dòng là 1 video. Phần nội dung chung (sản phẩm, thông điệp, ưu đãi) dùng cho tất cả, phần sau dấu <code>|</code> là điểm riêng của từng video. Bấm <strong>Xem trước</strong> để kiểm tra số video và chi phí trước khi giao cho AI.</p>
    </div>
    <a class="btn btn-secondary" href="{{ route('studio.index') }}">← Phòng sản xuất</a>
</div>

@if($preview)
    @php $e = $preview['estimate']; $b = $preview['budget']; @endphp
    <div class="card" id="preview">
        <h2>Xem trước: {{ count($preview['items']) }} video</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>#</th><th>Tên video</th><th>Nội dung riêng</th><th>Giờ đăng</th></tr></thead>
            <tbody>
            @foreach($preview['items'] as $i => $it)
                <tr><td>{{ $i + 1 }}</td><td><strong>{{ $it['title'] }}</strong></td>
                    <td class="small">{{ $it['brief'] ?: '—' }}</td>
                    <td class="small nowrap">{{ isset($preview['schedule'][$i]) ? $preview['schedule'][$i]->setTimezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : 'Ngay khi được duyệt' }}</td></tr>
            @endforeach
            </tbody>
        </table></div>

        <div class="grid grid-3" style="margin-top:12px">
            <div class="card stat"><div class="label">📝 Viết kịch bản ({{ count($preview['items']) }} lượt AI)</div><div class="value">{{ $usd($e['script_total']) }}</div><div class="small muted">≈ {{ $vnd($e['script_total']) }}</div></div>
            <div class="card stat"><div class="label">🎬 Làm phim{{ $e['render_paid'] ? ' Gemini '.$e['resolution'] : '' }}</div>
                <div class="value">{{ $e['render_paid'] ? $usd($e['video_total']) : '$0' }}</div>
                <div class="small muted">
                    @if(! $e['render_paid']) Đang dùng giả lập (Mock), chưa tốn tiền
                    @elseif($e['auto_render']) Tự làm phim ngay khi có kịch bản
                    @else Chỉ tốn khi bạn bấm "Làm phim" từng video
                    @endif</div></div>
            <div class="card stat"><div class="label">Sẽ tiêu ngay khi bấm tạo</div><div class="value">{{ $usd($e['now_total']) }}</div><div class="small muted">≈ {{ $vnd($e['now_total']) }}</div></div>
        </div>
        @foreach($e['warnings'] as $w)<div class="alert alert-warning">⚠ {{ $w }}</div>@endforeach
        @if($b['limit'] > 0 && $e['now_total'] > (float) $b['remaining'])
            <div class="alert alert-error">Chi phí này vượt phần ngân sách AI còn lại của tháng ({{ $usd($b['remaining']) }}); hệ thống sẽ chặn khi hết ngân sách.</div>
        @endif
        <p class="small muted">Còn {{ $preview['remaining_runs'] }} lượt AI hôm nay. Video được viết lần lượt trong hàng đợi; mỗi video vẫn phải được người có quyền duyệt trước khi đăng.</p>
        <button class="btn" form="bulk-form" name="confirm" value="1">✍️ Xác nhận giao {{ count($preview['items']) }} video cho Biên kịch AI</button>
    </div>
@endif

<div class="studio-grid">
<form method="POST" action="{{ route('studio.bulk.store') }}" class="card" id="bulk-form">
    @csrf
    @if($templates->isNotEmpty())
        <div class="field"><label for="template_id">Bắt đầu từ mẫu</label>
            <select id="template_id" name="template_id" data-fill-template>
                <option value="">— Không dùng mẫu —</option>
                @foreach($templates as $t)<option value="{{ $t->id }}" @selected($v('template_id') == $t->id)>{{ $t->name }}</option>@endforeach
            </select></div>
    @endif
    <div class="field"><label for="items">Danh sách video * <span class="hint">(mỗi dòng 1 video, tối đa {{ $maxItems }})</span></label>
        <textarea id="items" name="items" rows="8" required maxlength="30000" placeholder="Cà phê sữa đá | nhấn mạnh vị đậm, uống buổi sáng&#10;Bạc xỉu | dành cho người thích ngọt nhẹ&#10;Trà đào cam sả | mát lạnh ngày hè">{{ $v('items') }}</textarea>
        <div class="hint">Cú pháp: <code>Tên video | nội dung riêng</code>. Có thể bỏ phần sau dấu |.</div></div>
    <div class="field"><label for="brief">Nội dung chung cho mọi video</label>
        <textarea id="brief" name="brief" rows="5" maxlength="5000" placeholder="Sản phẩm, thương hiệu, khách hàng mục tiêu, ưu đãi đang chạy, điều cần tránh…">{{ $v('brief') }}</textarea>
        <div class="hint">AI còn tự tra Kho kiến thức và hồ sơ thương hiệu; chỉ ghi thông tin có thật.</div></div>
    <div class="grid grid-2">
        <div class="field"><label for="duration_seconds">Thời lượng mỗi video</label>
            <select id="duration_seconds" name="duration_seconds">
                @foreach(config('studio.durations') as $d)
                    <option value="{{ $d }}" @selected((int) $v('duration_seconds', 30) === $d)>{{ $d >= 60 ? ($d / 60).' phút' : $d.' giây' }}</option>
                @endforeach
            </select></div>
        <div class="field"><label for="social_account_id">Đăng lên fanpage</label>
            <select id="social_account_id" name="social_account_id"><option value="">— Chọn sau —</option>
                @foreach($fanpages as $f)<option value="{{ $f->id }}" @selected($v('social_account_id', $fanpages->count() === 1 ? $f->id : null) == $f->id)>{{ $f->name }}</option>@endforeach
            </select></div>
    </div>
    <details class="more-opts" @if($v('tone') || $v('campaign_id') || $v('start_at') || $v('auto_render')) open @endif>
        <summary>Tùy chọn thêm <span class="small muted">giọng điệu, chiến dịch, lịch đăng, tự làm phim</span></summary>
        <div class="grid grid-2">
            <div class="field"><label for="tone">Giọng điệu</label><input id="tone" name="tone" maxlength="100" value="{{ $v('tone') }}"></div>
            <div class="field"><label for="campaign_id">Chiến dịch</label>
                <select id="campaign_id" name="campaign_id"><option value="">— Không gắn —</option>
                    @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected($v('campaign_id') == $c->id)>{{ $c->name }}</option>@endforeach
                </select></div>
            <div class="field"><label for="start_at">Giờ đăng video đầu (giờ VN)</label>
                <input type="datetime-local" id="start_at" name="start_at" value="{{ $v('start_at') }}" min="{{ now('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i') }}">
                <div class="hint">Để trống = đăng ngay khi được duyệt.</div></div>
            <div class="field"><label for="every_hours">Các video sau cách nhau (giờ)</label>
                <input type="number" id="every_hours" name="every_hours" min="1" max="720" value="{{ $v('every_hours', 24) }}"></div>
        </div>
        <label class="checkbox"><input type="checkbox" name="auto_render" value="1" @checked($v('auto_render'))> Tự làm phim ngay khi có kịch bản</label>
        <div class="hint">Mặc định tắt: xem kịch bản trước rồi mới bấm "Làm phim" từng video, tránh tốn tiền làm phim cho kịch bản chưa ưng.</div>
    </details>
    <button class="btn">👀 Xem trước số video &amp; chi phí</button>

    <details class="more-opts" style="margin-top:14px">
        <summary>💾 Lưu phần chung làm mẫu</summary>
        <div class="field"><label for="tpl_name">Tên mẫu</label><input id="tpl_name" name="name" maxlength="150" placeholder="VD: Đồ uống mùa hè 30 giây"></div>
        <button class="btn btn-secondary btn-sm" formaction="{{ route('studio.templates.store') }}" formnovalidate>Lưu mẫu</button>
        <div class="hint">Lưu nội dung chung, thời lượng, fanpage, giọng điệu và chiến dịch để lần sau chọn lại.</div>
    </details>
</form>

<div class="card">
    <h2>Mẫu video đã lưu</h2>
    @forelse($templates as $t)
        <div style="display:flex;gap:8px;align-items:flex-start;justify-content:space-between;border-bottom:1px solid var(--border);padding:8px 0">
            <div><strong>{{ $t->name }}</strong>
                <div class="small muted">{{ $t->duration_seconds >= 60 ? ($t->duration_seconds / 60).' phút' : $t->duration_seconds.' giây' }}@if($t->socialAccount) · {{ $t->socialAccount->name }}@endif · dùng {{ $t->used_count }} lần</div>
                <div class="small muted">{{ \Illuminate\Support\Str::limit($t->brief, 120) }}</div></div>
            <form method="POST" action="{{ route('studio.templates.destroy', $t) }}" onsubmit="return confirm('Xóa mẫu {{ e($t->name) }}?')">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">Xóa</button></form>
        </div>
    @empty
        <p class="small muted">Chưa có mẫu. Lưu phần chung ở form bên trái, hoặc bấm "Lưu làm mẫu" trên trang một video có sẵn.</p>
    @endforelse
</div>
</div>

@include('studio._template_fill', ['templates' => $templates])
@endsection
