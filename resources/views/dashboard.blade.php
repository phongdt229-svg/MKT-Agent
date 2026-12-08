@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="page-head">
    <div><h1>Xin chào, {{ auth()->user()->name }}</h1><p class="muted">Tổng quan hoạt động Marketing</p></div>
    <div class="actions">
        @can('ai.plan')<a class="btn" href="{{ route('ai.index') }}">✨ Lập kế hoạch với AI</a>@endcan
        @can('tasks.manage')<a class="btn btn-secondary" href="{{ route('tasks.create') }}">+ Nhiệm vụ</a>@endcan
    </div>
</div>

<div class="grid grid-4">
    <div class="card stat"><div class="value">{{ $campaignCount }}</div><div class="label">Chiến dịch (chưa lưu trữ)</div></div>
    <div class="card stat"><div class="value">{{ $openTasks }}</div><div class="label">Nhiệm vụ đang mở</div></div>
    <div class="card stat">
        <div class="value">{{ $pendingApprovals ?? '—' }}</div>
        <div class="label">@if($pendingApprovals !== null)<a href="{{ route('approvals.index') }}">Đề xuất chờ duyệt</a>@else Đề xuất chờ duyệt @endif</div>
    </div>
    <div class="card stat"><div class="value">{{ $runsThisMonth }}</div><div class="label">AI Run tháng này · ~${{ number_format($costThisMonth, 4) }}</div></div>
</div>

<div class="grid grid-2">
    <div class="card">
        <h2>Việc của tôi</h2>
        @forelse($myTasks as $t)
            <div style="display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-bottom:1px dashed var(--border)">
                <a href="{{ route('tasks.show', $t) }}">{{ $t->title }}</a>
                <span>@include('partials.status', ['value' => $t->status, 'label' => $t->statusLabel()])
                    @if($t->due_at)<span class="small {{ $t->isOverdue() ? '' : 'muted' }}">{{ $t->due_at->format('d/m') }}</span>@endif</span>
            </div>
        @empty
            <p class="empty">Bạn không có nhiệm vụ đang mở.</p>
        @endforelse
    </div>
    <div class="card">
        <h2>Nhiệm vụ quá hạn</h2>
        @forelse($overdueTasks as $t)
            <div style="display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-bottom:1px dashed var(--border)">
                <span><a href="{{ route('tasks.show', $t) }}">{{ $t->title }}</a> <span class="muted small">{{ $t->campaign?->name }}</span></span>
                <span class="badge badge-red">Quá hạn {{ $t->due_at->format('d/m') }}</span>
            </div>
        @empty
            <p class="empty">Không có nhiệm vụ quá hạn 🎉</p>
        @endforelse
    </div>
</div>

<div class="card">
    <h2>Chiến dịch đang hoạt động</h2>
    @if($activeCampaigns->isEmpty())
        <p class="empty">Chưa có chiến dịch đang chạy. @can('campaigns.manage')<a href="{{ route('campaigns.create') }}">Tạo chiến dịch</a>@endcan</p>
    @else
        <table>
            <thead><tr><th>Tên</th><th>Trạng thái</th><th>Thời gian</th></tr></thead>
            <tbody>
            @foreach($activeCampaigns as $c)
                <tr>
                    <td><a href="{{ route('campaigns.show', $c) }}">{{ $c->name }}</a></td>
                    <td>@include('partials.status', ['value' => $c->status, 'label' => $c->statusLabel()])</td>
                    <td class="muted">{{ $c->start_at?->format('d/m/Y') }} – {{ $c->end_at?->format('d/m/Y') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
