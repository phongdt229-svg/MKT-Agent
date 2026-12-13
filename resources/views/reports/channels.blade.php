@extends('layouts.app')
@section('title', 'Phân tích kênh')
@section('content')
@php $num = fn ($x) => number_format((float) $x, 0, ',', '.'); @endphp
<div class="page-head"><div><h1>📊 Phân tích kênh</h1><p class="muted">Cộng dồn toàn thời gian, từ link theo dõi và form thu khách. Nguồn lấy theo utm_source.</p></div></div>
<div class="card table-wrap">
    <h2>Theo nguồn</h2>
    @if($sources->isEmpty())<p class="empty">Chưa có dữ liệu.</p>@else
    <table>
        <thead><tr><th>Nguồn</th><th class="num">Lượt bấm</th><th class="num">Khách</th><th class="num">Khách / lượt bấm</th><th class="num">Thành khách</th></tr></thead>
        <tbody>@foreach($sources as $r)
            <tr><td>{{ $r['source'] }}</td><td class="num">{{ $num($r['clicks']) }}</td><td class="num">{{ $num($r['leads']) }}</td>
                <td class="num">{{ $r['rate'] === null ? '—' : number_format($r['rate'], 1, ',', '.').'%' }}</td><td class="num">{{ $num($r['won']) }}</td></tr>
        @endforeach</tbody>
    </table>
    @endif
</div>
<div class="card table-wrap">
    <h2>Theo chiến dịch</h2>
    @if($campaigns->isEmpty())<p class="empty">Chưa có dữ liệu.</p>@else
    <table>
        <thead><tr><th>Chiến dịch</th><th class="num">Lượt bấm</th><th class="num">Khách</th><th class="num">Thành khách</th><th class="num">Chi phí (QC + AI)</th><th class="num">Chi phí / khách</th></tr></thead>
        <tbody>@foreach($campaigns as $r)
            <tr><td><a href="{{ route('campaigns.show', $r['campaign']) }}">{{ $r['campaign']->name }}</a></td><td class="num">{{ $num($r['clicks']) }}</td><td class="num">{{ $num($r['leads']) }}</td>
                <td class="num">{{ $num($r['won']) }}</td><td class="num">{{ $num($r['cost']) }}đ</td><td class="num">{{ $r['cpl'] === null ? '—' : $num($r['cpl']).'đ' }}</td></tr>
        @endforeach</tbody>
    </table>
    @endif
</div>
@endsection
