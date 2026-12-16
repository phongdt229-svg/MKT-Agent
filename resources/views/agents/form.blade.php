@extends('layouts.app')
@section('title', $agent->exists ? $agent->name : 'Thêm Agent')
@section('content')
@php $canManage = auth()->user()->hasPermission('agents.manage'); @endphp
<div class="page-head">
    @unless($agent->exists)
        <a class="btn btn-secondary" style="order:2" href="{{ route('agents.generate') }}">✨ Tạo từ mô tả công việc</a>
    @endunless
    <div><h1>{{ $agent->exists ? $agent->name : 'Thêm Agent' }}</h1>
        @if($agent->exists)<p class="muted">Mã <code>{{ $agent->code }}</code> · cấu hình phiên bản v{{ $agent->version }}</p>@endif</div>
</div>

@if(! $agent->exists && ($draft = session('agent_draft')))
    <div class="alert alert-info">
        <strong>{{ $draft['source'] === 'ai' ? '🤖 AI đã soạn bản nháp' : '⚡ Bản nháp theo mẫu' }}</strong>
        @if($draft['matched'])
            · chuyên môn nhận diện: {{ implode(', ', $draft['matched']) }}
        @endif
        @if($draft['run_id'])
            · <a href="{{ route('ai.runs.show', $draft['run_id']) }}">xem AI Run</a>
        @endif
        <div class="small">Kiểm tra và chỉnh sửa trước khi lưu. Agent chỉ được tạo khi bạn bấm <strong>Lưu</strong>.</div>
    </div>
    @if($draft['note'])
        <div class="alert alert-error">{{ $draft['note'] }}</div>
    @endif
@endif

<form class="card" method="POST" action="{{ $agent->exists ? route('agents.update', $agent) : route('agents.store') }}">
    @csrf
    @if($agent->exists) @method('PUT') @endif
    <fieldset @disabled(! $canManage) style="border:0;padding:0;margin:0">
    <div class="grid grid-2">
        <div class="field"><label for="name">Tên Agent *</label><input id="name" type="text" name="name" value="{{ old('name', $agent->name) }}" required></div>
        @unless($agent->exists)
        <div class="field"><label for="code">Mã định danh *</label><input id="code" type="text" name="code" value="{{ old('code') }}" required pattern="[a-z][a-z0-9_]*" placeholder="vd: content_writer">
            <div class="hint">Chữ thường, số, gạch dưới. Không đổi được sau khi tạo.</div></div>
        @endunless
        <div class="field"><label for="role">Vai trò chuyên môn *</label><input id="role" type="text" name="role" value="{{ old('role', $agent->role) }}" required></div>
        <div class="field"><label for="capabilities">Năng lực</label><input id="capabilities" type="text" name="capabilities" value="{{ old('capabilities', implode(', ', $agent->capabilities ?? [])) }}" placeholder="seo, keyword_research">
            <div class="hint">Phân tách bằng dấu phẩy — AI Manager dùng để chọn Agent phù hợp.</div></div>
        <div class="field"><label for="provider_id">Provider</label>
            <select id="provider_id" name="provider_id"><option value="">(chưa chọn)</option>
                @foreach($providers as $p)<option value="{{ $p->id }}" @selected((string) old('provider_id', $agent->provider_id) === (string) $p->id)>{{ $p->name }}{{ $p->enabled ? '' : ' (đã tắt)' }}</option>@endforeach
            </select></div>
        <div class="field"><label for="model">Model ưu tiên</label><input id="model" type="text" name="model" value="{{ old('model', $agent->model) }}" placeholder="để trống = model mặc định của Provider"></div>
    </div>
    <div class="field"><label for="description">Mô tả nhiệm vụ</label><textarea id="description" name="description">{{ old('description', $agent->description) }}</textarea></div>
    <div class="field"><label for="system_instructions">Hướng dẫn hệ thống (system instructions)</label>
        <textarea id="system_instructions" name="system_instructions" rows="8">{{ old('system_instructions', $agent->system_instructions) }}</textarea>
        <div class="hint">Không đưa API key hoặc bí mật vào hướng dẫn.</div></div>
    <div class="grid grid-2">
        <div class="field"><label for="input_schema">Input schema (JSON)</label>
            <textarea id="input_schema" name="input_schema" rows="6" style="font-family:monospace">{{ old('input_schema', $agent->input_schema ? json_encode($agent->input_schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea></div>
        <div class="field"><label for="output_schema">Output schema (JSON)</label>
            <textarea id="output_schema" name="output_schema" rows="6" style="font-family:monospace">{{ old('output_schema', $agent->output_schema ? json_encode($agent->output_schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea></div>
    </div>
    <div class="field"><label class="checkbox"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $agent->enabled))> Bật Agent</label></div>
    </fieldset>
    <div class="actions">
        @if($canManage)<button class="btn">Lưu</button>@endif
        <a class="btn btn-secondary" href="{{ route('agents.index') }}">Quay lại</a>
    </div>
</form>

@if($agent->exists && $agent->versions->isNotEmpty())
<div class="card">
    <h2>Lịch sử phiên bản cấu hình</h2>
    <ul class="timeline">
        @foreach($agent->versions as $v)
            <li class="small"><strong>v{{ $v->version }}</strong> · {{ $v->creator?->name }} · <span class="muted">{{ $v->created_at->format('d/m/Y H:i') }}</span>
                — model: {{ $v->snapshot['model'] ?? '(mặc định)' }}, provider #{{ $v->snapshot['provider_id'] ?? '—' }}</li>
        @endforeach
    </ul>
</div>
@endif
@endsection
