@extends('layouts.app')
@section('title', $campaign->name)
@section('content')
<div class="page-head">
    <div>
        <h1>{{ $campaign->name }}</h1>
        @include('partials.status', ['value' => $campaign->status, 'label' => $campaign->statusLabel()])
    </div>
    <div class="actions">
        @can('ai.plan')<a class="btn" href="{{ route('ai.index', ['campaign_id' => $campaign->id]) }}">✨ AI lập kế hoạch</a>@endcan
        @can('tasks.manage')<a class="btn btn-secondary" href="{{ route('tasks.create', ['campaign_id' => $campaign->id]) }}">+ Nhiệm vụ</a>@endcan
        @can('campaigns.manage')
            <a class="btn btn-secondary" href="{{ route('campaigns.edit', $campaign) }}">Sửa</a>
            @if($campaign->status !== 'archived')
            <form method="POST" action="{{ route('campaigns.destroy', $campaign) }}" onsubmit="return confirm('Lưu trữ chiến dịch này?')">
                @csrf @method('DELETE') <button class="btn btn-danger">Lưu trữ</button>
            </form>
            @endif
        @endcan
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <h2>Tổng quan</h2>
        <dl class="props">
            <dt>Mục tiêu</dt><dd>{!! nl2br(e($campaign->objective ?: '—')) !!}</dd>
            <dt>Khách hàng mục tiêu</dt><dd>{!! nl2br(e($campaign->target_audience ?: '—')) !!}</dd>
            <dt>Kênh</dt><dd>{{ implode(', ', $campaign->channels ?? []) ?: '—' }}</dd>
            <dt>Ngân sách</dt><dd>{{ $campaign->budget ? number_format($campaign->budget, 0, ',', '.').' '.$campaign->currency : '—' }}</dd>
            <dt>Thời gian</dt><dd>{{ $campaign->start_at?->format('d/m/Y') ?? '?' }} – {{ $campaign->end_at?->format('d/m/Y') ?? '?' }}</dd>
            <dt>Phụ trách</dt><dd>{{ $campaign->owner?->name ?? '—' }}</dd>
        </dl>
    </div>
    <div class="card">
        <h2>Kế hoạch AI</h2>
        @forelse($plans as $p)
            <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px dashed var(--border)">
                <a href="{{ route('ai.plans.show', $p) }}">{{ $p->title }}</a>
                @include('partials.status', ['value' => $p->status, 'label' => $p->statusLabel()])
            </div>
        @empty
            <p class="empty">Chưa có kế hoạch AI cho chiến dịch này.</p>
        @endforelse
    </div>
</div>

@include('campaigns._kpi', ['campaign' => $campaign, 'perf' => $perf])

<div class="card table-wrap">
    <h2>Nhiệm vụ ({{ $tasks->count() }})</h2>
    @include('tasks._table', ['tasks' => $tasks])
</div>
@endsection
