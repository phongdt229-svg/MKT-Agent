@extends('layouts.app')
@section('title', $task->exists ? 'Sửa nhiệm vụ' : 'Tạo nhiệm vụ')
@section('content')
@php $canManage = auth()->user()->hasPermission('tasks.manage'); @endphp
<div class="page-head"><h1>{{ $task->exists ? 'Sửa nhiệm vụ' : 'Tạo nhiệm vụ' }}</h1></div>

<form class="card" method="POST" action="{{ $task->exists ? route('tasks.update', $task) : route('tasks.store') }}">
    @csrf
    @if($task->exists) @method('PUT') @endif

    @if($canManage)
    <div class="field"><label for="title">Tiêu đề *</label>
        <input id="title" type="text" name="title" value="{{ old('title', $task->title) }}" required maxlength="255"></div>
    @else
        <p><strong>{{ $task->title }}</strong></p>
        <div class="alert alert-info">Bạn chỉ được cập nhật mô tả và kết quả bàn giao của nhiệm vụ được giao.</div>
    @endif

    <div class="field"><label for="description">Mô tả / yêu cầu</label>
        <textarea id="description" name="description" rows="5">{{ old('description', $task->description) }}</textarea></div>

    @if($canManage)
    <div class="grid grid-3">
        <div class="field"><label for="campaign_id">Chiến dịch</label>
            <select id="campaign_id" name="campaign_id"><option value="">(Nhiệm vụ độc lập)</option>
                @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected((string) old('campaign_id', $task->campaign_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
            </select></div>
        <div class="field"><label for="priority">Ưu tiên</label>
            <select id="priority" name="priority">
                @foreach(\App\Models\Task::PRIORITIES as $k => $v)<option value="{{ $k }}" @selected(old('priority', $task->priority) === $k)>{{ $v }}</option>@endforeach
            </select></div>
        <div class="field"><label for="due_at">Hạn hoàn thành</label>
            <input id="due_at" type="datetime-local" name="due_at" value="{{ old('due_at', $task->due_at?->format('Y-m-d\TH:i')) }}"></div>
        <div class="field"><label for="estimated_minutes">Ước lượng (phút)</label>
            <input id="estimated_minutes" type="number" min="0" name="estimated_minutes" value="{{ old('estimated_minutes', $task->estimated_minutes) }}"></div>
        @unless($task->exists)
        <div class="field"><label for="assignee">Phụ trách</label>
            <select id="assignee" name="assignee"><option value="">(chưa giao)</option>
                <optgroup label="Nhân viên">@foreach($users as $u)<option value="user:{{ $u->id }}" @selected(old('assignee') === 'user:'.$u->id)>{{ $u->name }}</option>@endforeach</optgroup>
                <optgroup label="Agent (đang hoạt động)">@foreach($agents as $a)<option value="agent:{{ $a->id }}" @selected(old('assignee') === 'agent:'.$a->id)>🤖 {{ $a->name }}</option>@endforeach</optgroup>
            </select></div>
        <div class="field"><label for="status">Trạng thái ban đầu</label>
            <select id="status" name="status"><option value="todo">Cần làm</option><option value="backlog" @selected(old('status') === 'backlog')>Backlog</option></select></div>
        @endunless
    </div>
    <div class="field"><label class="checkbox"><input type="hidden" name="requires_deliverable" value="0">
        <input type="checkbox" name="requires_deliverable" value="1" @checked(old('requires_deliverable', $task->requires_deliverable))> Bắt buộc có kết quả bàn giao trước khi hoàn thành</label></div>
    @endif

    @if($task->exists)
    <h3>Kết quả bàn giao</h3>
    <div class="field"><label for="result_summary">Tóm tắt kết quả</label>
        <textarea id="result_summary" name="result_summary">{{ old('result_summary', $task->result_summary) }}</textarea></div>
    <div class="field"><label for="result_url">Liên kết kết quả</label>
        <input id="result_url" type="url" name="result_url" value="{{ old('result_url', $task->result_url) }}" placeholder="https://..."></div>
    @endif

    <div class="actions">
        <button class="btn">Lưu</button>
        <a class="btn btn-secondary" href="{{ $task->exists ? route('tasks.show', $task) : route('tasks.index') }}">Hủy</a>
    </div>
</form>
@endsection
