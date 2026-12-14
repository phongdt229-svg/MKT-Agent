@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php($u = auth()->user())
<div class="page-head">
    <div><h1>Xin chào, {{ $u->name }} 👋</h1><p class="muted">Bạn muốn làm gì hôm nay?</p></div>
</div>

<div class="quick-actions">
    @can('studio.produce')
        <a class="qa-card" href="{{ route('studio.index') }}#new-video"><span class="qa-ic">🎬</span><span><b>Làm video quảng cáo</b><span class="small">AI viết kịch bản và làm phim</span></span></a>
        <a class="qa-card" href="{{ route('posts.index') }}#new-post"><span class="qa-ic">📝</span><span><b>Đăng bài ảnh / chữ</b><span class="small">AI gợi ý 3 caption để chọn</span></span></a>
    @endcan
    @if($pendingApprovals !== null)
        <a @class(['qa-card', 'qa-alert' => $pendingApprovals > 0]) href="{{ route('approvals.index') }}"><span class="qa-ic">✅</span><span><b>{{ $pendingApprovals > 0 ? $pendingApprovals.' mục chờ duyệt' : 'Không có gì chờ duyệt' }}</b><span class="small">Duyệt trước khi đăng thật</span></span></a>
    @endif
    @if($u->hasPermission('reports.view') || $u->hasPermission('studio.produce') || $u->hasPermission('approvals.decide'))
        <a class="qa-card" href="{{ route('reports.performance') }}"><span class="qa-ic">📈</span><span><b>Xem hiệu quả</b><span class="small">Lượt xem, tương tác bài đã đăng</span></span></a>
    @endif
    @if(! $u->hasPermission('studio.produce'))
        @can('ai.plan')<a class="qa-card" href="{{ route('ai.index') }}"><span class="qa-ic">✨</span><span><b>Lập kế hoạch với AI</b><span class="small">Nhập mục tiêu, AI chia việc</span></span></a>@endcan
        <a class="qa-card" href="{{ route('tasks.index') }}"><span class="qa-ic">📋</span><span><b>Việc của tôi</b><span class="small">{{ $openTasks }} nhiệm vụ đang mở</span></span></a>
    @endif
</div>

@if(\App\Support\UserGuide::showChecklist(auth()->user()))
    @php($onb = \App\Support\UserGuide::checklist(auth()->user()))
    @php($onbDone = collect($onb)->where('done', true)->count())
    <div class="card onb-card" id="quickstart">
        <div class="help-head">
            <div>
                <h2>{{ $onbDone === count($onb) ? '🎉 Bạn đã làm quen xong!' : '🧭 Bắt đầu nhanh' }} <span class="small muted">{{ $onbDone }}/{{ count($onb) }} việc</span></h2>
                <p class="small muted">{{ $onbDone === count($onb) ? 'Bạn đã thử hết các tính năng chính dành cho vai trò của mình.' : 'Việc nên làm tiếp:' }}</p>
            </div>
            <div class="actions">
                <a class="btn btn-secondary btn-sm" href="{{ route('dashboard', ['tour' => 1]) }}">▶ Tour 1 phút</a>
                <form method="POST" action="{{ route('onboarding.checklist') }}">@csrf <input type="hidden" name="show" value="0"><button class="btn btn-secondary btn-sm" title="Ẩn khung này (bật lại trong Hướng dẫn sử dụng)">Ẩn</button></form>
            </div>
        </div>
        @php($onbNext = collect($onb)->where('done', false)->take(3))
        @if($onbNext->isNotEmpty())
            <div class="onb-next">@foreach($onbNext as $it)<a href="{{ $it['url'] }}"><span>{{ $it['title'] }} →</span></a>@endforeach</div>
        @endif
        <details class="more-opts" style="margin-top:12px">
            <summary>Xem tất cả {{ count($onb) }} việc</summary>
            @include('partials.onboarding_list', ['items' => $onb])
        </details>
    </div>
@endif

<div class="grid grid-4">
    <div class="card stat"><div class="value">{{ $campaignCount }}</div><div class="label">Chiến dịch (chưa lưu trữ)</div></div>
    <div class="card stat"><div class="value">{{ $openTasks }}</div><div class="label">Nhiệm vụ đang mở</div></div>
    <div class="card stat">
        <div class="value">{{ $pendingApprovals ?? '—' }}</div>
        <div class="label">@if($pendingApprovals !== null)<a href="{{ route('approvals.index') }}">Đề xuất chờ duyệt</a>@else Đề xuất chờ duyệt @endif</div>
    </div>
    <div class="card stat"><div class="value">{{ $runsThisMonth }}</div><div class="label">AI Run tháng này · ~${{ number_format($costThisMonth, 4) }}</div></div>
</div>

@if($topPosts && $topPosts->isNotEmpty())
<div class="card">
    <div class="help-head"><h2>📈 Bài đăng nổi bật 30 ngày</h2><a class="btn btn-secondary btn-sm" href="{{ route('reports.performance') }}">Xem tất cả →</a></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Bài đăng</th><th class="num">Lượt xem</th><th class="num">Tiếp cận</th><th class="num">Tương tác</th></tr></thead>
        <tbody>@foreach($topPosts as $v)
            @php($m = $v->metrics)
            <tr><td><a href="{{ route('studio.show', $v) }}#metrics">{{ $v->title }}</a> <span class="small muted">{{ $v->published_at?->format('d/m') }}</span></td>
                <td class="num">{{ number_format($m['views'] ?? 0, 0, ',', '.') }}</td>
                <td class="num">{{ number_format($m['reach'] ?? 0, 0, ',', '.') }}</td>
                <td class="num">{{ number_format(($m['reactions'] ?? 0) + ($m['comments'] ?? 0) + ($m['shares'] ?? 0), 0, ',', '.') }}</td></tr>
        @endforeach</tbody>
    </table></div>
</div>
@endif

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
