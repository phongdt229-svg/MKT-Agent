@extends('layouts.app')
@section('title', 'Lịch nội dung')
@push('head')
<style>
    .cal-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
    .cal-head h1 { margin: 0; }
    .cal-nav { display: flex; gap: 6px; align-items: center; }
    .cal-wrap { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 16px; align-items: start; }
    @media (max-width: 1100px) { .cal-wrap { grid-template-columns: 1fr; } }
    .cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; background: #fff; }
    .cal .dow { padding: 8px; font-size: 12px; font-weight: 700; color: var(--muted); text-transform: uppercase; background: #f8fafc; border-bottom: 1px solid var(--border); }
    .cal .day { min-height: 118px; padding: 6px; border-right: 1px solid var(--border); border-bottom: 1px solid var(--border); display: flex; flex-direction: column; gap: 3px; }
    .cal .day:nth-child(7n) { border-right: 0; }
    .cal .day.out { background: #fafafa; }
    .cal .day.out .num { color: #c0c4cc; }
    .cal .day.weekend { background: #fcfcfd; }
    .cal .day.today { background: #eff6ff; box-shadow: inset 0 0 0 2px var(--primary); }
    .cal .num { font-weight: 700; font-size: 13px; }
    .cal .day.today .num::after { content: ' · Hôm nay'; font-weight: 600; color: var(--primary); font-size: 11px; }
    .ev { display: block; font-size: 11.5px; line-height: 1.3; padding: 2px 6px; border-radius: 6px; color: #1f2937; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; border-left: 3px solid var(--ec, #94a3b8); background: color-mix(in srgb, var(--ec, #94a3b8) 12%, #fff); }
    a.ev:hover { text-decoration: none; filter: brightness(.96); }
    .ev time { font-weight: 700; margin-right: 3px; }
    .ev-holiday { --ec: #e11d48; font-weight: 600; }
    .ev-scheduled { --ec: #2563eb; }
    .ev-planned { --ec: #a855f7; }
    .ev-published { --ec: #16a34a; }
    .ev-failed { --ec: #dc2626; }
    .ev-task { --ec: #f59e0b; }
    .ev-task-overdue { --ec: #dc2626; color: #991b1b; }
    .ev-task-done { --ec: #94a3b8; color: #64748b; text-decoration: line-through; }
    .ev-campaign { --ec: #0d9488; }
    .cal-legend { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
    .cal-legend .ev { display: inline-block; }
    .upcoming li { display: flex; gap: 10px; align-items: flex-start; padding: 8px 0; border-bottom: 1px solid var(--border); }
    .upcoming li:last-child { border-bottom: 0; }
    .upcoming .ic { font-size: 22px; width: 30px; text-align: center; }
    .upcoming .days { margin-left: auto; text-align: right; white-space: nowrap; }
</style>
@endpush
@section('content')
@php($dow = ['Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7', 'Chủ nhật'])
<div class="cal-head">
    <h1>📅 Lịch nội dung · tháng {{ $first->format('m/Y') }}</h1>
    <div class="cal-nav">
        <a class="btn btn-secondary btn-sm" href="{{ route('calendar', ['month' => $prev]) }}" aria-label="Tháng trước">‹ Tháng trước</a>
        <a class="btn btn-secondary btn-sm" href="{{ route('calendar') }}">Hôm nay</a>
        <a class="btn btn-secondary btn-sm" href="{{ route('calendar', ['month' => $next]) }}" aria-label="Tháng sau">Tháng sau ›</a>
    </div>
</div>

<div class="cal-wrap">
    <div>
        <div class="cal" role="grid" aria-label="Lịch tháng {{ $first->format('m/Y') }}">
            @foreach($dow as $d)<div class="dow" role="columnheader">{{ $d }}</div>@endforeach
            @foreach($weeks as $week)
                @foreach($week as $day)
                    @php($key = $day->format('Y-m-d'))
                    <div role="gridcell" @class(['day', 'out' => $day->month !== $first->month, 'today' => $key === $today, 'weekend' => $day->isWeekend()])>
                        <span class="num">{{ $day->day }}</span>
                        @foreach($items[$key] ?? [] as $ev)
                            @if($ev['url'])
                                <a class="ev ev-{{ $ev['type'] }}" href="{{ $ev['url'] }}" title="{{ $ev['label'] }}">{{ $ev['icon'] }} @if($ev['time'])<time>{{ $ev['time'] }}</time>@endif{{ $ev['label'] }}</a>
                            @else
                                <span class="ev ev-{{ $ev['type'] }}" title="{{ $ev['label'] }}">{{ $ev['icon'] }} {{ $ev['label'] }}</span>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            @endforeach
        </div>
        <div class="cal-legend small">
            <span class="ev ev-holiday">🎉 Ngày lễ / sự kiện</span>
            <span class="ev ev-scheduled">⏰ Video hẹn giờ đăng</span>
            <span class="ev ev-planned">📝 Dự kiến đăng (chưa duyệt)</span>
            <span class="ev ev-published">📣 Đã đăng</span>
            <span class="ev ev-task">📌 Deadline nhiệm vụ</span>
            <span class="ev ev-task-overdue">📌 Quá hạn</span>
            <span class="ev ev-campaign">🚀 Chiến dịch</span>
        </div>
    </div>

    <aside class="card">
        <h2 style="margin-top:0">🗓️ Dịp lễ sắp tới</h2>
        <p class="small muted">Lên kế hoạch sớm 3–4 tuần để kịp làm nội dung và chạy quảng cáo.</p>
        <ul class="clean upcoming">
            @forelse($upcoming as $e)
                <li>
                    <span class="ic">{{ $e['icon'] }}</span>
                    <span>
                        <strong>{{ $e['name'] }}</strong><br>
                        <span class="small muted">{{ \Carbon\Carbon::parse($e['date'])->format('d/m/Y') }}</span>
                        @if($canPlan && $e['days'] >= 3)
                            <br><a class="small" href="{{ route('ai.index', ['objective' => 'Lên kế hoạch chiến dịch marketing cho dịp '.$e['name'].' ('.\Carbon\Carbon::parse($e['date'])->format('d/m/Y').'): nội dung, video fanpage và lịch đăng bài.', 'period_end' => $e['date']]) }}">✨ Lập kế hoạch với AI</a>
                        @endif
                    </span>
                    <span class="days small">@if($e['days'] === 0)<strong style="color:#e11d48">Hôm nay</strong>@else còn<br><strong>{{ $e['days'] }}</strong> ngày @endif</span>
                </li>
            @empty
                <li class="muted">Không có dịp lễ nào trong 90 ngày tới.</li>
            @endforelse
        </ul>
    </aside>
</div>
@endsection
