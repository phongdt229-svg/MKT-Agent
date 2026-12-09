@extends('layouts.app')
@section('title', 'Sửa kết quả')
@section('content')
<div class="page-head">
    <div><h1>Sửa kết quả bàn giao</h1><p class="muted">{{ $task->title }} · lưu sẽ tạo phiên bản v{{ $task->deliverable_version + 1 }} (không ghi đè v{{ $deliverable->version }}).</p></div>
    <a class="btn btn-secondary" href="{{ route('tasks.show', $task) }}">← Quay lại</a>
</div>
<form method="POST" action="{{ route('tasks.deliverable.update', $task) }}" class="card">
    @csrf @method('PUT')
    <div class="field"><label for="summary">Tóm tắt *</label>
        <textarea id="summary" name="summary" rows="2" required maxlength="1000">{{ old('summary', $deliverable->summary) }}</textarea></div>
    <div class="field"><label for="content">Nội dung (Markdown) *</label>
        <textarea id="content" name="content" rows="24" required maxlength="60000" style="font-family:ui-monospace,Consolas,monospace;font-size:13px">{{ old('content', $deliverable->content) }}</textarea>
        <div class="hint">Hỗ trợ Markdown: # tiêu đề, **đậm**, - danh sách, | bảng |.</div></div>
    <div class="field"><label for="note">Ghi chú phiên bản</label>
        <input id="note" name="note" value="{{ old('note') }}" maxlength="1000" placeholder="VD: Sửa số liệu theo dữ liệu thật"></div>
    <div class="actions"><button class="btn">Lưu phiên bản mới</button><a class="btn btn-secondary" href="{{ route('tasks.show', $task) }}">Hủy</a></div>
</form>
@endsection
