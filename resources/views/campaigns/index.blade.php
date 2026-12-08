@extends('layouts.app')
@section('title', 'Chiến dịch')
@section('content')
<div class="page-head">
    <div><h1>Chiến dịch</h1><p class="muted">Quản lý chiến dịch Marketing tập trung</p></div>
    @can('campaigns.manage')<a class="btn" href="{{ route('campaigns.create') }}">+ Tạo chiến dịch</a>@endcan
</div>

<form class="card filters" method="GET">
    <div><label for="q">Tìm kiếm</label><input id="q" type="text" name="q" value="{{ request('q') }}" placeholder="Tên chiến dịch"></div>
    <div><label for="status">Trạng thái</label>
        <select id="status" name="status"><option value="">Tất cả</option>
            @foreach(\App\Models\Campaign::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
        </select></div>
    <button class="btn btn-secondary">Lọc</button>
</form>

<div class="card table-wrap">
    @if($campaigns->isEmpty())
        <p class="empty">Chưa có chiến dịch nào.</p>
    @else
    <table>
        <thead><tr><th>Tên</th><th>Trạng thái</th><th>Phụ trách</th><th>Thời gian</th><th>Ngân sách</th><th>Nhiệm vụ</th></tr></thead>
        <tbody>
        @foreach($campaigns as $c)
            <tr>
                <td><a href="{{ route('campaigns.show', $c) }}"><strong>{{ $c->name }}</strong></a></td>
                <td>@include('partials.status', ['value' => $c->status, 'label' => $c->statusLabel()])</td>
                <td>{{ $c->owner?->name ?? '—' }}</td>
                <td class="muted">{{ $c->start_at?->format('d/m/Y') ?? '?' }} – {{ $c->end_at?->format('d/m/Y') ?? '?' }}</td>
                <td>{{ $c->budget ? number_format($c->budget, 0, ',', '.').' '.$c->currency : '—' }}</td>
                <td>{{ $c->tasks_count }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $campaigns->links() }}
    @endif
</div>
@endsection
