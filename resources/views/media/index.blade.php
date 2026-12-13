@extends('layouts.app')
@section('title', 'Thư viện file')
@section('content')
<div class="page-head">
    <div><h1>🖼️ Thư viện file</h1>
        <p class="muted">Logo, ảnh sản phẩm, clip quay sẵn và tài liệu brief của cả nhóm. Dùng khi tạo bài đăng ảnh, ghép clip vào video và đính kèm nhiệm vụ.</p></div>
</div>

@if($canUpload)
<div class="card">
    <h2>Tải file lên</h2>
    <form method="POST" action="{{ route('media.store') }}" enctype="multipart/form-data" class="grid grid-3 upload-grid">
        @csrf
        <div class="field"><label for="files">Chọn file (tối đa {{ config('media.max_files_per_upload') }} file)</label>
            <input id="files" type="file" name="files[]" multiple required
                   accept="{{ collect(config('media.types'))->flatten()->map(fn ($e) => '.'.$e)->implode(',') }}"></div>
        <div class="field"><label for="title">Tên hiển thị (khi tải 1 file)</label><input id="title" name="title" maxlength="200" value="{{ old('title') }}" placeholder="VD: Logo nền trong suốt"></div>
        <div class="field"><label for="campaign_id">Chiến dịch</label>
            <select id="campaign_id" name="campaign_id"><option value="">(không gắn)</option>
                @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected(old('campaign_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div><button class="btn">⬆️ Tải lên</button></div>
    </form>
    <p class="small muted">Ảnh JPG/PNG/WEBP/GIF ≤ {{ round(config('media.max_kb.image') / 1024) }} MB · Video MP4/MOV/WEBM ≤ {{ round(config('media.max_kb.video') / 1024) }} MB · Tài liệu PDF/Word/Excel/PowerPoint/TXT/CSV ≤ {{ round(config('media.max_kb.document') / 1024) }} MB.
        File được lưu riêng tư, chỉ người trong tổ chức xem được.</p>
    @error('files')<div class="error">{{ $message }}</div>@enderror
    @foreach($errors->get('files.*') as $msgs)<div class="error">{{ $msgs[0] }}</div>@endforeach
</div>
@endif

<div class="card actions">
    <a class="btn btn-sm {{ $kind ? 'btn-secondary' : '' }}" href="{{ route('media.index', array_filter(['q' => $q])) }}">Tất cả ({{ $counts->sum() }})</a>
    @foreach(\App\Models\MediaAsset::KINDS as $k => $label)
        <a class="btn btn-sm {{ $kind === $k ? '' : 'btn-secondary' }}" href="{{ route('media.index', array_filter(['kind' => $k, 'q' => $q])) }}">{{ $label }} ({{ $counts[$k] ?? 0 }})</a>
    @endforeach
    <form method="GET" action="{{ route('media.index') }}" class="inline-form" style="margin-left:auto">
        @if($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif
        <label for="q" class="d-none">Tìm file</label><input id="q" name="q" value="{{ $q }}" placeholder="Tìm theo tên…">
        <button class="btn btn-secondary btn-sm">Tìm</button>
    </form>
</div>

@if($assets->isEmpty())
    <div class="card"><p class="empty">Chưa có file nào{{ $q ? ' khớp "'.$q.'"' : '' }}.</p></div>
@else
<div class="media-grid">
    @foreach($assets as $a)
        <div class="media-card">
            <a class="media-thumb" href="{{ $a->url() }}" target="_blank" rel="noopener" aria-label="Mở {{ $a->displayName() }}">
                @if($a->kind === 'image')<img src="{{ $a->url() }}" alt="" loading="lazy">
                @elseif($a->kind === 'video')<video src="{{ $a->url() }}#t=0.5" preload="metadata" muted></video><span class="media-badge">▶ {{ $a->duration ? round($a->duration).'s' : 'video' }}</span>
                @else<span class="media-doc" aria-hidden="true">{{ $a->icon() }}</span>@endif
            </a>
            <div class="media-info">
                <div class="media-name" title="{{ $a->original_name }}">{{ $a->displayName() }}</div>
                <div class="small muted">{{ $a->humanSize() }}@if($a->width) · {{ $a->width }}×{{ $a->height }}@endif · {{ $a->uploader?->name ?? '—' }}</div>
                <div class="small muted">{{ $a->created_at->format('d/m/Y') }}@if($a->campaign) · {{ $a->campaign->name }}@endif
                    @if($a->attachable_type === \App\Models\Task::class) · <a href="{{ route('tasks.show', $a->attachable_id) }}">nhiệm vụ #{{ $a->attachable_id }}</a>@endif</div>
                <div class="media-actions">
                    <a class="btn btn-secondary btn-sm" href="{{ $a->url(true) }}">Tải về</a>
                    @if($canUpload && ((int) $a->uploaded_by === auth()->id() || auth()->user()->hasPermission('campaigns.manage')))
                        <form method="POST" action="{{ route('media.destroy', $a) }}" onsubmit="return confirm('Xóa vĩnh viễn file này?')">@csrf @method('DELETE')
                            <button class="btn btn-secondary btn-sm" aria-label="Xóa {{ $a->displayName() }}">🗑️</button></form>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
</div>
{{ $assets->links() }}
@endif
@endsection
