@extends('layouts.app')
@section('title', 'Chỉnh sửa đề xuất')
@section('content')
<div class="page-head">
    <div><h1>Chỉnh sửa đề xuất</h1><p class="muted">{{ $plan->title }} — lưu sẽ tạo phiên bản v{{ $plan->current_version + 1 }} (phiên bản cũ được giữ nguyên).</p></div>
</div>
<form method="POST" action="{{ route('ai.plans.update', $plan) }}">
    @csrf @method('PUT')
    <div class="card">
        <div class="field"><label for="summary">Tóm tắt mục tiêu</label><textarea id="summary" name="summary">{{ old('summary', $content['summary']) }}</textarea></div>
        <div class="field"><label for="note">Ghi chú thay đổi</label><input id="note" type="text" name="note" maxlength="1000" value="{{ old('note') }}"></div>
    </div>
    <div class="card table-wrap">
        <h2>Nhiệm vụ</h2>
        <table>
            <thead><tr><th>Tiêu đề / mô tả</th><th>Agent</th><th>Ưu tiên</th><th>Hạn (ngày)</th><th>Phút</th><th>Xóa</th></tr></thead>
            <tbody>
            @foreach(array_merge($content['tasks'], [['title' => '', 'description' => '', 'agent_code' => null, 'priority' => 'normal', 'due_in_days' => null, 'estimated_minutes' => null]]) as $i => $t)
                <tr>
                    <td style="min-width:280px">
                        <input aria-label="Tiêu đề" type="text" name="tasks[{{ $i }}][title]" value="{{ $t['title'] }}" placeholder="{{ $t['title'] === '' ? '+ Thêm nhiệm vụ mới' : '' }}">
                        <textarea aria-label="Mô tả" name="tasks[{{ $i }}][description]" rows="2" style="margin-top:4px;min-height:50px">{{ $t['description'] }}</textarea>
                    </td>
                    <td><select aria-label="Agent" name="tasks[{{ $i }}][agent_code]"><option value="">Nhân sự</option>
                        @foreach($agents as $code => $name)<option value="{{ $code }}" @selected($t['agent_code'] === $code)>{{ $name }}</option>@endforeach</select></td>
                    <td><select aria-label="Ưu tiên" name="tasks[{{ $i }}][priority]">
                        @foreach(\App\Models\Task::PRIORITIES as $k => $v)<option value="{{ $k }}" @selected($t['priority'] === $k)>{{ $v }}</option>@endforeach</select></td>
                    <td><input aria-label="Hạn (ngày)" type="number" min="0" max="365" name="tasks[{{ $i }}][due_in_days]" value="{{ $t['due_in_days'] }}" style="width:80px"></td>
                    <td><input aria-label="Ước lượng phút" type="number" min="0" name="tasks[{{ $i }}][estimated_minutes]" value="{{ $t['estimated_minutes'] }}" style="width:90px"></td>
                    <td><label class="checkbox"><input type="checkbox" name="tasks[{{ $i }}][remove]" value="1"> <span class="d-none">Xóa</span></label></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="actions">
        <button class="btn">Lưu phiên bản mới</button>
        <a class="btn btn-secondary" href="{{ route('ai.plans.show', $plan) }}">Hủy</a>
    </div>
</form>
@endsection
