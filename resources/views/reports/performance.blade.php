@extends('layouts.app')
@section('title', 'Hiệu quả bài đăng')
@section('content')
@php
    $num = fn ($x) => number_format((float) $x, 0, ',', '.');
    $pct = fn ($x) => $x === null ? '—' : number_format($x, 2, ',', '.').'%';
    $q = fn (array $over) => route('reports.performance', array_filter(array_merge(['days' => $days, 'sort' => $sort, 'campaign_id' => $campaignId, 'kind' => $kind], $over)));
@endphp
<div class="page-head">
    <div>
        <h1>📈 Hiệu quả bài đăng</h1>
        <p class="muted">Lượt xem, tiếp cận và tương tác của video và bài ảnh / chữ đã đăng fanpage. Số liệu tự cập nhật mỗi giờ.</p>
    </div>
    <form method="GET" class="actions filter-inline">
        <select name="days" onchange="this.form.submit()" aria-label="Khoảng thời gian">
            @foreach([7 => '7 ngày', 30 => '30 ngày', 90 => '90 ngày', 365 => '1 năm'] as $d => $l)<option value="{{ $d }}" @selected($days === $d)>{{ $l }} qua</option>@endforeach
        </select>
        <select name="campaign_id" onchange="this.form.submit()" aria-label="Chiến dịch">
            <option value="">Mọi chiến dịch</option>
            @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected($campaignId === $c->id)>{{ $c->name }}</option>@endforeach
        </select>
        <select name="kind" onchange="this.form.submit()" aria-label="Loại bài">
            <option value="">Mọi loại bài</option>
            <option value="video" @selected($kind === 'video')>🎬 Video</option>
            <option value="post" @selected($kind === 'post')>📝 Ảnh / chữ</option>
        </select>
        <input type="hidden" name="sort" value="{{ $sort }}">
    </form>
</div>

<div class="grid grid-4">
    <div class="card stat"><div class="value">{{ $num($totals['posts']) }}</div><div class="label">Bài đã đăng</div></div>
    <div class="card stat"><div class="value">{{ $num($totals['views']) }}</div><div class="label">Lượt xem</div></div>
    <div class="card stat"><div class="value">{{ $num($totals['reach']) }}</div><div class="label">Tiếp cận</div></div>
    <div class="card stat"><div class="value">{{ $num($totals['engagements']) }}</div><div class="label">Tương tác · tỉ lệ {{ $pct($totals['rate']) }}</div></div>
</div>

<div class="card">
    <h2>💡 Gợi ý tối ưu</h2>
    @forelse($insights as $i)
        <p><strong>{{ $i['title'] }}:</strong> {{ $i['best'] }} đang hiệu quả nhất, tỉ lệ tương tác {{ $pct($i['rate']) }} ({{ $i['posts'] }} bài), so với {{ $pct($i['worst_rate']) }} của {{ $i['worst'] }}.</p>
    @empty
        <p class="muted small">Chưa đủ dữ liệu: cần ít nhất 2 nhóm, mỗi nhóm {{ \App\Services\Marketing\ContentInsights::MIN_POSTS }} bài có số tiếp cận, trong khoảng thời gian đang chọn.</p>
    @endforelse
    @if($insights)<p class="small muted">Số bài còn ít nên chỉ nên xem là gợi ý để thử.@if($simulated) <strong>Có số liệu mô phỏng</strong>, đừng dùng để quyết định thật.@endif</p>@endif
</div>

<div class="card table-wrap">
    <h2>Từng bài đăng</h2>
    @if($rows->isEmpty())
        <p class="empty">Chưa có bài đăng nào trong khoảng thời gian này.</p>
    @else
    <table>
        <thead><tr>
            <th>Bài đăng</th>
            @foreach(['published' => 'Ngày đăng', 'views' => 'Lượt xem', 'reach' => 'Tiếp cận', 'engagements' => 'Tương tác', 'rate' => 'Tỉ lệ TT'] as $k => $l)
                <th @class(['num' => $k !== 'published'])><a href="{{ $q(['sort' => $k]) }}" @if($sort === $k) aria-current="true" style="font-weight:700" @endif>{{ $l }}{{ $sort === $k ? ' ↓' : '' }}</a></th>
            @endforeach
            <th class="num">Bình luận</th><th class="num">Chia sẻ</th><th class="num">Xem TB</th>
        </tr></thead>
        <tbody>
        @foreach($rows as $r)
            @php($v = $r['video'])
            <tr>
                <td><a href="{{ $r['url'] }}#metrics">{{ $v->title }}</a>
                    <div class="small muted">{{ $r['kind'] }} · {{ $v->socialAccount?->name }}@if($v->campaign) · {{ $v->campaign->name }}@endif
                        @if(($v->metrics['source'] ?? null) === 'mock') · <span class="badge">mô phỏng</span>@endif</div></td>
                <td class="nowrap">{{ $v->published_at?->setTimezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}</td>
                <td class="num">{{ $num($r['views']) }}</td>
                <td class="num">{{ $num($r['reach']) }}</td>
                <td class="num">{{ $num($r['engagements']) }}</td>
                <td class="num">{{ $pct($r['rate']) }}</td>
                <td class="num">{{ $num($r['comments']) }}</td>
                <td class="num">{{ $num($r['shares']) }}</td>
                <td class="num">{{ $r['avg_watch'] !== null ? number_format($r['avg_watch'], 1, ',', '.').'s' : '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>

@if($byCampaign->count() > 1)
<div class="card table-wrap">
    <h2>Theo chiến dịch</h2>
    <table>
        <thead><tr><th>Chiến dịch</th><th class="num">Bài</th><th class="num">Lượt xem</th><th class="num">Tương tác</th></tr></thead>
        <tbody>@foreach($byCampaign as $name => $g)
            <tr><td>{{ $name }}</td><td class="num">{{ $g['posts'] }}</td><td class="num">{{ $num($g['views']) }}</td><td class="num">{{ $num($g['engagements']) }}</td></tr>
        @endforeach</tbody>
    </table>
</div>
@endif
<p class="small muted">Với bài ảnh / chữ, cột "Lượt xem" là số lần bài được hiển thị. Tỉ lệ tương tác = (cảm xúc + bình luận + chia sẻ) / tiếp cận. Fanpage thật cần token có quyền <code>read_insights</code> và <code>pages_read_engagement</code> để lấy lượt xem và tiếp cận.</p>
@endsection
