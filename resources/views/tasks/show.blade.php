@extends('layouts.app')
@section('title', $task->title)
@if($task->execution_status === 'running')
    @push('head')<meta http-equiv="refresh" content="4">@endpush
@endif
@section('content')
<div class="page-head">
    <div>
        <h1>{{ $task->title }}</h1>
        @include('partials.status', ['value' => $task->status, 'label' => $task->statusLabel()])
        @if($task->source === 'ai_plan')<span class="badge badge-ai">Tạo từ kế hoạch AI đã duyệt</span>@endif
        @if($task->isOverdue())<span class="badge badge-red">Quá hạn</span>@endif
        @if($task->executionLabel())<span class="badge badge-ai">🤖 {{ $task->executionLabel() }}</span>@endif
    </div>
    <div class="actions">
        @can('update', $task)<a class="btn btn-secondary" href="{{ route('tasks.edit', $task) }}">Sửa</a>@endcan
    </div>
</div>

@include('tasks._execution', ['task' => $task, 'deliverable' => $deliverable])

<div class="grid grid-2">
    <div>
        <div class="card">
            <h2>Thông tin</h2>
            <dl class="props">
                <dt>Chiến dịch</dt><dd>@if($task->campaign)<a href="{{ route('campaigns.show', $task->campaign) }}">{{ $task->campaign->name }}</a>@else (độc lập) @endif</dd>
                @if($task->plan)<dt>Kế hoạch AI</dt><dd><a href="{{ route('ai.plans.show', $task->plan) }}">{{ $task->plan->title }}</a></dd>@endif
                @if($task->parent)<dt>Nhiệm vụ cha</dt><dd><a href="{{ route('tasks.show', $task->parent) }}">{{ $task->parent->title }}</a></dd>@endif
                <dt>Ưu tiên</dt><dd>{{ $task->priorityLabel() }}</dd>
                <dt>Phụ trách</dt><dd>{{ $task->assigneeName() ?? '(chưa giao)' }}</dd>
                <dt>Hạn</dt><dd>{{ $task->due_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                <dt>Ước lượng</dt><dd>{{ $task->estimated_minutes ? $task->estimated_minutes.' phút' : '—' }}</dd>
                <dt>Bắt buộc bàn giao</dt><dd>{{ $task->requires_deliverable ? 'Có' : 'Không' }}</dd>
                <dt>Người tạo</dt><dd>{{ $task->creator?->name ?? '—' }} · {{ $task->created_at->format('d/m/Y H:i') }}</dd>
                @if($task->status === 'blocked')<dt>Lý do bị chặn</dt><dd>{{ $task->blocked_reason }}</dd>@endif
            </dl>
            <h3>Mô tả</h3>
            <p>{!! nl2br(e($task->description ?: '—')) !!}</p>
            <h3>Kết quả bàn giao</h3>
            <p>{!! nl2br(e($task->result_summary ?: '—')) !!}</p>
            @if($task->result_url)<p><a href="{{ $task->result_url }}" target="_blank" rel="noopener noreferrer">{{ $task->result_url }}</a></p>@endif
        </div>

        <div class="card" id="attachments">
            <h2>📎 File đính kèm</h2>
            @php $files = $task->attachments()->with('uploader:id,name')->get(); @endphp
            @if($files->isEmpty())<p class="muted small">Chưa có file nào.</p>@else
            <ul class="file-list">
                @foreach($files as $f)
                    <li>
                        @if($f->kind === 'image')<a href="{{ $f->url() }}" target="_blank" rel="noopener"><img src="{{ $f->url() }}" alt="" loading="lazy" class="file-thumb"></a>
                        @else<span class="file-icon" aria-hidden="true">{{ $f->icon() }}</span>@endif
                        <div class="file-meta"><a href="{{ $f->url() }}" target="_blank" rel="noopener">{{ $f->displayName() }}</a>
                            <div class="small muted">{{ $f->humanSize() }} · {{ $f->uploader?->name }} · {{ $f->created_at->format('d/m/Y H:i') }}</div></div>
                        <a class="btn btn-secondary btn-sm" href="{{ $f->url(true) }}">Tải về</a>
                        @if((int) $f->uploaded_by === auth()->id() || auth()->user()->hasPermission('campaigns.manage'))
                            <form method="POST" action="{{ route('media.destroy', $f) }}" onsubmit="return confirm('Xóa file này?')">@csrf @method('DELETE')<button class="btn btn-secondary btn-sm" aria-label="Xóa {{ $f->displayName() }}">🗑️</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
            @endif
            @if(auth()->user()->can('comment', $task) && (auth()->user()->hasPermission('media.manage') || auth()->user()->can('update', $task)))
            <form method="POST" action="{{ route('tasks.attachments', $task) }}" enctype="multipart/form-data" class="upload-form">
                @csrf
                <label for="task-files" class="small">Thêm file (ảnh, video, PDF, Word, Excel… tối đa {{ config('media.max_files_per_upload') }} file)</label>
                <input id="task-files" type="file" name="files[]" multiple required>
                <button class="btn btn-sm">📎 Đính kèm</button>
            </form>
            @error('files')<div class="error">{{ $message }}</div>@enderror
            @error('files.*')<div class="error">{{ $message }}</div>@enderror
            @endif
        </div>

        <div class="card">
            <h2>Bình luận</h2>
            <form method="POST" action="{{ route('tasks.comment', $task) }}">
                @csrf
                <div class="field"><label for="body" class="d-none">Bình luận</label><textarea id="body" name="body" required placeholder="Viết bình luận..."></textarea></div>
                <button class="btn btn-sm">Gửi</button>
            </form>
            <ul class="timeline">
                @foreach($task->comments as $c)
                    <li><strong>{{ $c->user?->name }}</strong> <span class="muted small">{{ $c->created_at->format('d/m/Y H:i') }}</span><br>{!! nl2br(e($c->body)) !!}</li>
                @endforeach
            </ul>
        </div>
    </div>

    <div>
        @can('transition', $task)
        @if(\App\Models\Task::TRANSITIONS[$task->status])
        <div class="card">
            <h2>Chuyển trạng thái</h2>
            <form method="POST" action="{{ route('tasks.transition', $task) }}">
                @csrf
                <div class="field"><label for="status">Trạng thái mới</label>
                    <select id="status" name="status">
                        @foreach(\App\Models\Task::TRANSITIONS[$task->status] as $next)<option value="{{ $next }}">{{ \App\Models\Task::STATUSES[$next] }}</option>@endforeach
                    </select></div>
                <div class="field"><label for="reason">Lý do (bắt buộc khi "Bị chặn")</label><input id="reason" type="text" name="reason" maxlength="500"></div>
                <button class="btn">Cập nhật</button>
            </form>
        </div>
        @endif
        @endcan

        @can('assign', $task)
        <div class="card">
            <h2>Phân công</h2>
            <form method="POST" action="{{ route('tasks.assign', $task) }}" class="inline-form">
                @csrf
                <label for="assignee" class="d-none">Người phụ trách</label>
                <select id="assignee" name="assignee"><option value="">(bỏ phân công)</option>
                    <optgroup label="Nhân viên">@foreach($users as $u)<option value="user:{{ $u->id }}" @selected($task->assignee_type === 'user' && $task->assignee_id == $u->id)>{{ $u->name }}</option>@endforeach</optgroup>
                    <optgroup label="Agent (đang hoạt động)">@foreach($agents as $a)<option value="agent:{{ $a->id }}" @selected($task->assignee_type === 'agent' && $task->assignee_id == $a->id)>🤖 {{ $a->name }}</option>@endforeach</optgroup>
                </select>
                <button class="btn btn-secondary">Lưu</button>
            </form>
        </div>
        @endcan

        <div class="card">
            <h2>Lịch sử thay đổi</h2>
            <ul class="timeline">
                @forelse($task->histories as $h)
                    <li class="small">
                        <strong>{{ $h->user?->name ?? 'Hệ thống' }}</strong> · <span class="muted">{{ $h->created_at->format('d/m/Y H:i') }}</span><br>
                        @if($h->field === 'created') Tạo nhiệm vụ
                        @else <code>{{ $h->field }}</code>: <span class="muted">{{ $h->old_value ?? '∅' }}</span> → {{ $h->new_value ?? '∅' }} @endif
                    </li>
                @empty
                    <li class="muted">Chưa có lịch sử.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
