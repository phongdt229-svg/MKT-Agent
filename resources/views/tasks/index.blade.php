@extends('layouts.app')
@section('title', 'Nhiệm vụ')
@section('content')
<div class="page-head">
    <div><h1>Nhiệm vụ</h1><p class="muted">{{ auth()->user()->hasPermission('tasks.view_all') ? 'Tất cả nhiệm vụ trong tổ chức' : 'Nhiệm vụ được giao cho bạn hoặc do bạn tạo' }}</p></div>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('tasks.board', request()->query()) }}">Xem Kanban</a>
        @can('tasks.manage')<a class="btn" href="{{ route('tasks.create') }}">+ Nhiệm vụ</a>@endcan
    </div>
</div>
@include('tasks._filters')
<div class="card table-wrap">
    @include('tasks._table', ['tasks' => $tasks, 'showCampaign' => true])
    {{ $tasks->links() }}
</div>
@endsection
