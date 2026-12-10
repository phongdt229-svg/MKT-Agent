@extends('layouts.app')
@section('title', 'Thông báo')
@section('content')
<div class="page-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <h1>🔔 Thông báo @if($unread)<span class="badge badge-red">{{ $unread }} chưa đọc</span>@endif</h1>
    <div style="display:flex;gap:8px;align-items:center">
        <a class="btn btn-sm {{ $filter === 'all' ? '' : 'btn-secondary' }}" href="{{ route('notifications.index') }}">Tất cả</a>
        <a class="btn btn-sm {{ $filter === 'unread' ? '' : 'btn-secondary' }}" href="{{ route('notifications.index', ['filter' => 'unread']) }}">Chưa đọc</a>
        @if($unread)
            <form method="POST" action="{{ route('notifications.read_all') }}">@csrf <button class="btn btn-secondary btn-sm">✓ Đánh dấu đã đọc hết</button></form>
        @endif
    </div>
</div>

<div class="card" style="padding:0">
    @forelse($notifications as $n)
        <a class="notice-row {{ $n->read_at ? '' : 'is-unread' }}" href="{{ route('notifications.open', $n->id) }}">
            <span class="notice-ic">{{ $n->data['icon'] ?? '🔔' }}</span>
            <span class="notice-txt">
                <b>{{ $n->data['title'] ?? '' }}</b>
                <span class="small muted">{{ $n->data['body'] ?? '' }}</span>
            </span>
            <span class="small muted" title="{{ $n->created_at->format('d/m/Y H:i') }}" style="white-space:nowrap">{{ $n->created_at->diffForHumans() }}</span>
        </a>
    @empty
        <p class="empty" style="padding:24px">{{ $filter === 'unread' ? 'Không có thông báo chưa đọc. 🎉' : 'Chưa có thông báo nào.' }}</p>
    @endforelse
</div>
{{ $notifications->links() }}
@endsection
