@extends('layouts.app')
@section('title', $provider->exists ? 'Sửa Provider' : 'Thêm Provider')
@section('content')
<div class="page-head"><h1>{{ $provider->exists ? 'Sửa Provider: '.$provider->name : 'Thêm Provider' }}</h1></div>

<form class="card" method="POST" action="{{ $provider->exists ? route('providers.update', $provider) : route('providers.store') }}" autocomplete="off">
    @csrf
    @if($provider->exists) @method('PUT') @endif
    <div class="grid grid-2">
        <div class="field"><label for="name">Tên hiển thị *</label><input id="name" type="text" name="name" value="{{ old('name', $provider->name) }}" required></div>
        <div class="field"><label for="type">Loại Provider *</label>
            <select id="type" name="type">
                @foreach(config('ai.provider_types') as $k => $v)<option value="{{ $k }}" @selected(old('type', $provider->type) === $k)>{{ $v }}</option>@endforeach
            </select></div>
        <div class="field"><label for="base_url">Base URL</label><input id="base_url" type="url" name="base_url" value="{{ old('base_url', $provider->base_url) }}" placeholder="để trống với Anthropic">
            <div class="hint">Bắt buộc với OpenAI-compatible (vd: https://api.example.com/v1).</div></div>
        <div class="field"><label for="default_model">Model mặc định *</label><input id="default_model" type="text" name="default_model" value="{{ old('default_model', $provider->default_model) }}" required>
            <div class="hint">Claude: claude-opus-5-5 (mặc định), claude-sonnet-5-5, claude-haiku-5-5</div></div>
        <div class="field"><label for="models">Model khác được phép</label><input id="models" type="text" name="models" value="{{ old('models', implode(', ', $provider->models ?? [])) }}"></div>
        <div class="field"><label for="timeout_seconds">Timeout (giây)</label><input id="timeout_seconds" type="number" min="5" max="900" name="timeout_seconds" value="{{ old('timeout_seconds', $provider->timeout_seconds) }}"></div>
    </div>
    <div class="field">
        <label for="api_key">API key</label>
        <input id="api_key" type="password" name="api_key" value="" autocomplete="new-password" placeholder="{{ $provider->exists && $provider->hasApiKey() ? 'Đã lưu '.$provider->maskedKey().' — để trống nếu không đổi' : 'Nhập API key' }}">
        <div class="hint">Được mã hóa khi lưu, không hiển thị lại và không ghi vào log. Nhập giá trị mới để thay (rotate) key.</div>
    </div>
    <div class="field"><label class="checkbox"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $provider->enabled))> Cho phép sử dụng</label></div>
    <div class="actions">
        <button class="btn">Lưu</button>
        <a class="btn btn-secondary" href="{{ route('providers.index') }}">Hủy</a>
    </div>
</form>
@endsection
