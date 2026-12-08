@extends('layouts.app')
@section('title', 'Bảng Kanban')
@section('content')
<div class="page-head">
    <div><h1>Bảng Kanban</h1><p class="muted">Chuyển trạng thái theo quy tắc nghiệp vụ</p></div>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('tasks.index', request()->query()) }}">Xem danh sách</a>
        @can('tasks.manage')<a class="btn" href="{{ route('tasks.create') }}">+ Nhiệm vụ</a>@endcan
    </div>
</div>
@include('tasks._filters', ['hideStatus' => true])

<div class="board">
@foreach(\App\Models\Task::STATUSES as $status => $label)
    @php $items = $grouped->get($status, collect()); @endphp
    <section class="column" aria-label="{{ $label }}">
        <h3><span>{{ $label }}</span><span class="badge">{{ $items->count() }}</span></h3>
        @foreach($items as $t)
            <div class="task-card">
                <a class="title" href="{{ route('tasks.show', $t) }}">{{ $t->title }}</a>
                <div class="meta">
                    <span>{{ $t->priorityLabel() }}</span>
                    @if($t->source === 'ai_plan')<span class="badge badge-ai">AI</span>@endif
                    @if($t->assigneeName())<span>· {{ $t->assigneeName() }}</span>@endif
                    @if($t->due_at)<span class="{{ $t->isOverdue() ? 'badge badge-red' : '' }}">· {{ $t->due_at->format('d/m') }}</span>@endif
                </div>
                @if($t->campaign)<div class="meta">{{ $t->campaign->name }}</div>@endif
                @can('transition', $t)
                    @if(\App\Models\Task::TRANSITIONS[$t->status])
                    <form class="inline-form" method="POST" action="{{ route('tasks.transition', $t) }}">
                        @csrf
                        <label class="d-none" for="tr-{{ $t->id }}">Chuyển trạng thái</label>
                        <select id="tr-{{ $t->id }}" name="status" style="font-size:12px;padding:3px">
                            @foreach(\App\Models\Task::TRANSITIONS[$t->status] as $next)<option value="{{ $next }}">→ {{ \App\Models\Task::STATUSES[$next] }}</option>@endforeach
                        </select>
                        <button class="btn btn-secondary btn-sm">Chuyển</button>
                    </form>
                    @endif
                @endcan
            </div>
        @endforeach
    </section>
@endforeach
</div>
<p class="muted small">Chuyển sang "Bị chặn" cần nhập lý do — hãy thực hiện tại trang chi tiết nhiệm vụ.</p>
@endsection
