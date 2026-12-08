@extends('layouts.app')
@section('title', 'Audit Log')
@section('content')
<div class="page-head"><div><h1>Audit Log</h1><p class="muted">Nhật ký thao tác quan trọng (không chứa API key hay mật khẩu).</p></div></div>
<form class="card filters" method="GET">
    <div><label for="action">Hành động bắt đầu bằng</label><input id="action" type="text" name="action" value="{{ request('action') }}" placeholder="vd: approval, provider, task"></div>
    <button class="btn btn-secondary">Lọc</button>
</form>
<div class="card table-wrap">
    @if($logs->isEmpty())
        <p class="empty">Chưa có bản ghi.</p>
    @else
    <table>
        <thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Hành động</th><th>Đối tượng</th><th>IP</th><th>Chi tiết</th></tr></thead>
        <tbody>
        @foreach($logs as $l)
            <tr>
                <td class="small">{{ $l->created_at->format('d/m/Y H:i:s') }}</td>
                <td>{{ $l->actor?->name ?? 'Hệ thống' }}</td>
                <td><code>{{ $l->action }}</code></td>
                <td>{{ $l->subject_type }} #{{ $l->subject_id }}</td>
                <td class="small muted">{{ $l->ip }}</td>
                <td class="small"><code>{{ $l->metadata ? json_encode($l->metadata, JSON_UNESCAPED_UNICODE) : '' }}</code></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $logs->links() }}
    @endif
</div>
@endsection
