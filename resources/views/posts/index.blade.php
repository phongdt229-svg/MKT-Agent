@extends('layouts.app')
@section('title', 'Bài đăng ảnh / chữ')
@if($posts->getCollection()->contains(fn ($p) => $p->isBusy()))
    @push('head')<meta http-equiv="refresh" content="6">@endpush
@endif
@section('content')
<div class="page-head">
    <div>
        <h1>📝 Bài đăng ảnh / chữ</h1>
        <p class="muted">AI gợi ý 3 phiên bản caption → bạn chọn &amp; sửa → người khác duyệt → tự đăng lên fanpage (ngay hoặc theo giờ hẹn).</p>
    </div>
</div>

<div class="grid grid-4">
    @foreach(['draft' => 'Nháp', 'pending_approval' => 'Chờ duyệt đăng', 'scheduled' => 'Đã duyệt · hẹn giờ', 'published' => 'Đã đăng'] as $k => $label)
        <a class="card stat" href="{{ route('posts.index', ['status' => $k]) }}"><div class="label">{{ $label }}</div><div class="value">{{ $counts[$k] ?? 0 }}</div></a>
    @endforeach
</div>

<div class="studio-grid">
    @if(auth()->user()->hasPermission('studio.produce'))
    <div class="card" id="new-post">
        <h2>Tạo bài mới</h2>
        <form method="POST" action="{{ route('posts.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="field"><label for="title">Tên bài (nội bộ) *</label>
                <input id="title" name="title" value="{{ old('title') }}" required maxlength="200" placeholder="VD: Khai trương chi nhánh Quận 7"></div>
            <div class="field"><label for="type">Loại bài *</label>
                <select id="type" name="type">
                    @foreach(\App\Models\SocialPost::TYPES as $k => $label)<option value="{{ $k }}" @selected(old('type', 'photo') === $k)>{{ $label }}</option>@endforeach
                </select>
                <div class="hint">1 ảnh: chọn đúng 1 ảnh. Album: 2–{{ \App\Models\SocialPost::MAX_PHOTOS }} ảnh.</div></div>
            <div class="field"><label for="brief">Ý tưởng cho AI viết caption</label>
                <textarea id="brief" name="brief" maxlength="3000" rows="4" placeholder="Sản phẩm, ưu đãi có thật, khách hàng mục tiêu, giọng điệu…">{{ old('brief') }}</textarea></div>
            <div class="field"><label for="photos">Tải ảnh mới lên</label>
                <input type="file" id="photos" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
                <div class="hint">Ảnh được lưu vào Thư viện file. Tối đa {{ round(config('media.max_kb.image') / 1024) }} MB/ảnh.</div></div>
            @if($images->isNotEmpty())
                <div class="field"><label>…hoặc chọn ảnh trong thư viện</label>
                    <div class="photo-pick">
                        @foreach($images as $img)
                            <label title="{{ $img->displayName() }}"><input type="checkbox" name="media_ids[]" value="{{ $img->id }}" @checked(in_array($img->id, old('media_ids', [])))><img src="{{ $img->url() }}" alt="{{ $img->displayName() }}" loading="lazy"></label>
                        @endforeach
                    </div></div>
            @endif
            <div class="field"><label for="social_account_id">Đăng lên fanpage</label>
                <select id="social_account_id" name="social_account_id">
                    <option value="">— Chọn sau —</option>
                    @foreach($fanpages as $f)<option value="{{ $f->id }}" @selected(old('social_account_id', $fanpages->count() === 1 ? $f->id : null) == $f->id)>{{ $f->name }}{{ $f->isManual() ? ' (đăng tay)' : ($f->isLive() || str_contains($f->name, 'giả lập') ? '' : ' (giả lập)') }}</option>@endforeach
                </select></div>
            <div class="field"><label class="checkbox"><input type="checkbox" name="ask_ai" value="1" @checked(old('ask_ai', true))> Nhờ AI viết 3 phiên bản caption</label></div>
            <details class="more-opts" @if(old('message') || old('campaign_id') || old('scheduled_at')) open @endif>
                <summary>Tùy chọn thêm <span class="small muted">tự viết caption, chiến dịch, hẹn giờ</span></summary>
            <div class="field"><label for="message">Tự viết caption (để trống nếu nhờ AI)</label>
                <textarea id="message" name="message" maxlength="5000" rows="3">{{ old('message') }}</textarea></div>
            <div class="field"><label for="campaign_id">Chiến dịch</label>
                <select id="campaign_id" name="campaign_id"><option value="">— Không gắn chiến dịch —</option>
                    @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected(old('campaign_id') == $c->id)>{{ $c->name }}</option>@endforeach
                </select></div>
            <div class="field"><label for="scheduled_at">Hẹn giờ đăng (giờ Việt Nam)</label>
                <input type="datetime-local" id="scheduled_at" name="scheduled_at" value="{{ old('scheduled_at') }}" min="{{ now('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i') }}">
                <div class="hint">Để trống = đăng ngay khi được duyệt.</div></div>
            </details>
            <button class="btn" style="width:100%">Tạo bài đăng</button>
            <p class="small muted">Bài chỉ lên fanpage sau khi người có quyền phê duyệt bấm duyệt.</p>
        </form>
    </div>
    @endif

    <div class="card table-wrap">
        <div class="actions" style="margin-bottom:10px">
            <a class="btn btn-sm {{ $status ? 'btn-secondary' : '' }}" href="{{ route('posts.index') }}">Tất cả</a>
            @foreach(\App\Models\SocialPost::STATUSES as $k => $label)
                @if(($counts[$k] ?? 0) > 0)
                    <a class="btn btn-sm {{ $status === $k ? '' : 'btn-secondary' }}" href="{{ route('posts.index', ['status' => $k]) }}">{{ $label }} ({{ $counts[$k] }})</a>
                @endif
            @endforeach
        </div>
        @if($posts->isEmpty())
            <p class="empty">Chưa có bài đăng nào. Hãy tạo bài đầu tiên ở khung bên trái.</p>
        @else
        <table>
            <thead><tr><th>Bài đăng</th><th>Trạng thái</th><th>Fanpage</th><th>Giờ đăng</th><th>Người tạo</th></tr></thead>
            <tbody>
            @foreach($posts as $p)
                <tr>
                    <td><a href="{{ route('posts.show', $p) }}"><strong>{{ $p->title }}</strong></a>
                        <div class="small muted">{{ $p->typeLabel() }}@if($p->type !== 'text') · {{ count($p->media_ids ?? []) }} ảnh @endif @if($p->campaign) · {{ $p->campaign->name }}@endif
                            @if($p->ai_status === 'running') · ✍️ AI đang viết… @endif</div></td>
                    <td>@include('partials.status', ['value' => $p->status, 'label' => $p->statusLabel()])</td>
                    <td>{{ $p->socialAccount?->name ?? '—' }}</td>
                    <td class="small">{{ ($p->published_at ?? $p->scheduled_at)?->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m') ?? '—' }}</td>
                    <td>{{ $p->creator?->name }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $posts->links() }}
        @endif
    </div>
</div>
@endsection
