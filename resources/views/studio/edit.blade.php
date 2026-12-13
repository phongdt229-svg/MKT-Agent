@extends('layouts.app')
@section('title', 'Sửa kịch bản')
@section('content')
@php
    $s = $video->script;
    $scenes = old('scenes', $s['scenes'] ?? []);
@endphp
<div class="page-head">
    <div><h1>Sửa kịch bản & caption</h1><p class="muted">{{ $video->title }} · lưu sẽ tạo phiên bản v{{ $video->script_version + 1 }}.</p></div>
    <a class="btn btn-secondary" href="{{ route('studio.show', $video) }}">← Quay lại</a>
</div>
@if($video->hasVideo())
    <div class="alert alert-info">Chỉ sửa caption/hashtag thì giữ nguyên video. Nếu sửa <strong>cảnh quay</strong>, video hiện tại sẽ bị bỏ và cần làm phim lại.</div>
@endif

<form method="POST" action="{{ route('studio.update', $video) }}">
    @csrf @method('PUT')
    <div class="grid grid-2">
        <div class="card">
            <h2>Bài đăng fanpage</h2>
            <div class="field"><label for="social_account_id">Fanpage</label>
                <select id="social_account_id" name="social_account_id"><option value="">— Chưa chọn —</option>
                    @foreach($fanpages as $f)<option value="{{ $f->id }}" @selected(old('social_account_id', $video->social_account_id) == $f->id)>{{ $f->name }}{{ $f->isManual() ? ' (đăng tay)' : ($f->isLive() || str_contains($f->name, 'giả lập') ? '' : ' (giả lập)') }}</option>@endforeach
                </select></div>
            <div class="field"><label for="caption">Caption *</label>
                <textarea id="caption" name="caption" rows="9" required maxlength="2200">{{ old('caption', $video->caption) }}</textarea></div>
            <div class="field"><label for="hashtags">Hashtag</label>
                <input id="hashtags" name="hashtags" value="{{ old('hashtags', implode(' ', $video->hashtags ?? [])) }}" maxlength="1000">
                <div class="hint">Cách nhau bởi dấu cách, tối đa 15.</div></div>
        </div>
        <div class="card">
            <h2>Thông tin kịch bản</h2>
            <div class="field"><label for="title">Tiêu đề video</label><input id="title" name="title" value="{{ old('title', $s['title'] ?? '') }}" maxlength="200"></div>
            <div class="field"><label for="logline">Ý tưởng chính</label><textarea id="logline" name="logline" rows="2" maxlength="500">{{ old('logline', $s['logline'] ?? '') }}</textarea></div>
            <div class="field"><label for="music">Nhạc nền</label><input id="music" name="music" value="{{ old('music', $s['music'] ?? '') }}" maxlength="300"></div>
            <div class="field"><label for="call_to_action">Kêu gọi hành động</label><input id="call_to_action" name="call_to_action" value="{{ old('call_to_action', $s['call_to_action'] ?? '') }}" maxlength="300"></div>
            <div class="field"><label for="note">Ghi chú phiên bản</label><input id="note" name="note" value="{{ old('note') }}" maxlength="1000" placeholder="VD: Sửa caption theo góp ý"></div>
        </div>
    </div>

    <div class="card">
        <h2>Cảnh quay ({{ count($scenes) }})</h2>
        @foreach($scenes as $i => $sc)
            <div class="scene-edit">
                <div class="actions" style="justify-content:space-between">
                    <strong>Cảnh #{{ $i + 1 }}</strong>
                    <label class="checkbox"><input type="checkbox" name="scenes[{{ $i }}][remove]" value="1"> Xóa cảnh này</label>
                </div>
                <div class="grid grid-2">
                    <div class="field"><label for="v{{ $i }}">Hình ảnh</label><textarea id="v{{ $i }}" name="scenes[{{ $i }}][visual]" rows="2" maxlength="1000">{{ $sc['visual'] ?? '' }}</textarea></div>
                    <div class="field"><label for="vo{{ $i }}">Lời thoại</label><textarea id="vo{{ $i }}" name="scenes[{{ $i }}][voiceover]" rows="2" maxlength="1000">{{ $sc['voiceover'] ?? '' }}</textarea></div>
                    <div class="field"><label for="p{{ $i }}">Prompt cho AI làm phim (tiếng Anh)</label><textarea id="p{{ $i }}" name="scenes[{{ $i }}][video_prompt]" rows="2" maxlength="1500">{{ $sc['video_prompt'] ?? '' }}</textarea></div>
                    <div class="grid grid-2">
                        <div class="field"><label for="o{{ $i }}">Chữ trên màn hình</label><input id="o{{ $i }}" name="scenes[{{ $i }}][on_screen_text]" value="{{ $sc['on_screen_text'] ?? '' }}" maxlength="200"></div>
                        <div class="field"><label for="d{{ $i }}">Giây</label><input id="d{{ $i }}" type="number" min="2" max="15" name="scenes[{{ $i }}][duration_seconds]" value="{{ $sc['duration_seconds'] ?? 5 }}"></div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="actions"><button class="btn">Lưu phiên bản mới</button><a class="btn btn-secondary" href="{{ route('studio.show', $video) }}">Hủy</a></div>
</form>
@endsection
