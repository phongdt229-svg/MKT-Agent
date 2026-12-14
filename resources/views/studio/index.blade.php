@extends('layouts.app')
@section('title', 'Sản xuất video')
@if($projects->getCollection()->contains(fn ($p) => $p->isBusy()))
    @push('head')<meta http-equiv="refresh" content="6">@endpush
@endif
@section('content')
<div class="page-head">
    <div>
        <h1>🎬 Phòng sản xuất video</h1>
        <p class="muted">Biên kịch AI viết kịch bản → Đạo diễn AI làm phim ngang 16:9 → người duyệt kiểm tra → Quản lý Fanpage đăng kèm caption.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        @if(auth()->user()->hasPermission('studio.produce'))<a class="btn btn-secondary" href="{{ route('studio.bulk') }}">🎞️ Tạo nhiều video</a>@endif
        <a class="btn btn-secondary" href="{{ route('reports.estimate') }}">🧮 Ước tính chi phí</a>
    </div>
</div>

<div class="grid grid-4">
    @foreach(['scripting' => 'Đang viết kịch bản', 'rendering' => 'Đang làm phim', 'pending_approval' => 'Chờ duyệt đăng', 'published' => 'Đã đăng fanpage'] as $k => $label)
        <a class="card stat" href="{{ route('studio.index', ['status' => $k]) }}"><div class="label">{{ $label }}</div><div class="value">{{ $counts[$k] ?? 0 }}</div></a>
    @endforeach
</div>

<div class="studio-grid">
    @if(auth()->user()->hasPermission('studio.produce'))
    <div class="card" id="new-video">
        <h2>Tạo video mới</h2>
        <form method="POST" action="{{ route('studio.store') }}">
            @csrf
            @if($templates->isNotEmpty())
                <div class="field"><label for="template_id">Bắt đầu từ mẫu</label>
                    <select id="template_id" data-fill-template>
                        <option value="">— Không dùng mẫu —</option>
                        @foreach($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                    </select></div>
            @endif
            <div class="field"><label for="title">Tên video *</label>
                <input id="title" name="title" value="{{ old('title') }}" required maxlength="200" placeholder="VD: Ra mắt tính năng chốt đơn 1 chạm"></div>
            <div class="field"><label for="brief">Nội dung / yêu cầu cho Biên kịch *</label>
                <textarea id="brief" name="brief" required maxlength="5000" rows="6" placeholder="Sản phẩm, khách hàng mục tiêu, thông điệp chính, ưu đãi (nếu có), điều cần tránh…">{{ old('brief') }}</textarea>
                <div class="hint">Chỉ ghi thông tin có thật. AI sẽ không tự bịa giá hay khuyến mãi.</div></div>
            <div class="grid grid-2">
                <div class="field"><label for="duration_seconds">Thời lượng</label>
                    <select id="duration_seconds" name="duration_seconds">
                        @foreach(config('studio.durations') as $d)
                            <option value="{{ $d }}" @selected((int) old('duration_seconds', config('studio.default_duration')) === $d)>{{ $d >= 60 ? ($d / 60).' phút' : $d.' giây' }}</option>
                        @endforeach
                    </select></div>
            <div class="field"><label for="social_account_id">Đăng lên fanpage</label>
                <select id="social_account_id" name="social_account_id">
                    <option value="">— Chọn sau —</option>
                    @foreach($fanpages as $f)<option value="{{ $f->id }}" @selected(old('social_account_id', $fanpages->count() === 1 ? $f->id : null) == $f->id)>{{ $f->name }}{{ $f->isManual() ? ' (đăng tay)' : ($f->isLive() || str_contains($f->name, 'giả lập') ? '' : ' (giả lập)') }}</option>@endforeach
                </select>
                @if($fanpages->isEmpty())<div class="hint">Chưa có fanpage. @can('providers.manage')<a href="{{ route('fanpages.create') }}">Thêm fanpage</a>@endcan</div>@endif
            </div>
            </div>
            <details class="more-opts" @if(old('tone') || old('campaign_id') || old('scheduled_at')) open @endif>
                <summary>Tùy chọn thêm <span class="small muted">giọng điệu, chiến dịch, hẹn giờ</span></summary>
            <div class="field"><label for="tone">Giọng điệu</label>
                <input id="tone" name="tone" value="{{ old('tone') }}" maxlength="100" placeholder="VD: gần gũi, hài hước, truyền cảm hứng"></div>
            <div class="field"><label for="campaign_id">Chiến dịch</label>
                <select id="campaign_id" name="campaign_id"><option value="">— Không gắn chiến dịch —</option>
                    @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected(old('campaign_id') == $c->id)>{{ $c->name }}</option>@endforeach
                </select></div>
            <div class="field"><label for="scheduled_at">Hẹn giờ đăng (giờ Việt Nam)</label>
                <input type="datetime-local" id="scheduled_at" name="scheduled_at" value="{{ old('scheduled_at') }}" min="{{ now('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i') }}">
                <div class="hint">Để trống = đăng ngay khi được duyệt. Có giờ hẹn = duyệt xong sẽ tự đăng đúng giờ.</div></div>
            <div class="field"><label class="checkbox"><input type="checkbox" name="auto_render" value="1" @checked(old('auto_render', true))> Tự làm phim ngay khi có kịch bản</label></div>
                <p class="small muted">Khung hình: ngang 16:9.</p>
            </details>
            <button class="btn" style="width:100%">✍️ Giao Biên kịch AI viết kịch bản</button>
            <p class="small muted">Video chỉ được đăng lên fanpage sau khi người có quyền phê duyệt bấm duyệt.</p>
        </form>
    </div>
    @endif

    <div class="card table-wrap">
        <div class="actions" style="margin-bottom:10px">
            <a class="btn btn-sm {{ $status ? 'btn-secondary' : '' }}" href="{{ route('studio.index') }}">Tất cả</a>
            @foreach(\App\Models\VideoProject::STATUSES as $k => $label)
                @if(($counts[$k] ?? 0) > 0)
                    <a class="btn btn-sm {{ $status === $k ? '' : 'btn-secondary' }}" href="{{ route('studio.index', ['status' => $k]) }}">{{ $label }} ({{ $counts[$k] }})</a>
                @endif
            @endforeach
        </div>
        @if($projects->isEmpty())
            <p class="empty">Chưa có video nào. Hãy tạo video đầu tiên ở khung bên trái.</p>
        @else
        <table>
            <thead><tr><th>Video</th><th>Trạng thái</th><th>Fanpage</th><th>Người tạo</th><th>Cập nhật</th></tr></thead>
            <tbody>
            @foreach($projects as $p)
                <tr>
                    <td><a href="{{ route('studio.show', $p) }}"><strong>{{ $p->title }}</strong></a>
                        <div class="small muted">{{ $p->aspect_ratio }} · {{ $p->duration_seconds >= 60 ? ($p->duration_seconds / 60).' phút' : $p->duration_seconds.' giây' }}@if($p->campaign) · {{ $p->campaign->name }}@endif</div></td>
                    <td>@include('partials.status', ['value' => $p->status, 'label' => $p->statusLabel()])</td>
                    <td>{{ $p->socialAccount?->name ?? '—' }}</td>
                    <td>{{ $p->requester?->name }}</td>
                    <td class="muted small">{{ $p->updated_at->format('d/m H:i') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $projects->links() }}
        @endif
    </div>
</div>
@include('studio._template_fill', ['templates' => $templates])
@endsection
