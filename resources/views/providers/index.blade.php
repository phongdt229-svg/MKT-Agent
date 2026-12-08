@extends('layouts.app')
@section('title', 'AI Provider')
@section('content')
<div class="page-head">
    <div><h1>AI Provider</h1><p class="muted">Cấu hình nhà cung cấp AI. API key được mã hóa và không bao giờ hiển thị lại.</p></div>
    @can('providers.manage')<a class="btn" href="{{ route('providers.create') }}">+ Thêm Provider</a>@endcan
</div>
<div class="card table-wrap">
    @if($providers->isEmpty())
        <p class="empty">Chưa có Provider nào.</p>
    @else
    <table>
        <thead><tr><th>Tên</th><th>Loại</th><th>Model mặc định</th><th>API key</th><th>Kiểm tra gần nhất</th><th>Agent</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
        @foreach($providers as $p)
            <tr>
                <td><strong>{{ $p->name }}</strong>@if($p->base_url)<div class="small muted">{{ $p->base_url }}</div>@endif</td>
                <td>{{ $p->typeLabel() }}</td>
                <td><code>{{ $p->default_model }}</code></td>
                <td><code>{{ $p->type === 'mock' ? 'không cần' : $p->maskedKey() }}</code></td>
                <td>
                    @if($p->last_checked_at)
                        <span class="badge {{ $p->last_check_status === 'ok' ? 'badge-green' : 'badge-red' }}">{{ $p->last_check_status === 'ok' ? 'OK' : 'Lỗi' }}</span>
                        <div class="small muted">{{ $p->last_checked_at->format('d/m H:i') }} · {{ \Illuminate\Support\Str::limit($p->last_check_message, 60) }}</div>
                    @else <span class="muted">Chưa kiểm tra</span> @endif
                </td>
                <td>{{ $p->agents_count }}</td>
                <td>{!! $p->enabled ? '<span class="badge badge-green">Bật</span>' : '<span class="badge">Tắt</span>' !!}</td>
                <td class="actions">
                    @can('providers.manage')
                        <form method="POST" action="{{ route('providers.test', $p) }}">@csrf <button class="btn btn-secondary btn-sm">Kiểm tra</button></form>
                        <a class="btn btn-secondary btn-sm" href="{{ route('providers.edit', $p) }}">Sửa</a>
                    @endcan
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>
@endsection
