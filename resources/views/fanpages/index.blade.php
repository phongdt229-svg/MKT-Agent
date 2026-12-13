@extends('layouts.app')
@section('title', 'Fanpage')
@section('content')
<div class="page-head">
    <div><h1>📘 Fanpage Facebook</h1><p class="muted">Nơi Quản lý Fanpage đăng video đã được duyệt. Page Access Token được mã hóa và không bao giờ hiển thị lại.</p></div>
    @can('providers.manage')<a class="btn" href="{{ route('fanpages.create') }}">+ Thêm fanpage</a>@endcan
</div>
<div class="card table-wrap">
    @if($fanpages->isEmpty())
        <p class="empty">Chưa có fanpage nào.</p>
    @else
    <table>
        <thead><tr><th>Fanpage</th><th>Chế độ</th><th>Token</th><th>Kiểm tra gần nhất</th><th>Đã đăng</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
        @foreach($fanpages as $f)
            <tr>
                <td><strong>{{ $f->name }}</strong><div class="small muted">Page ID: {{ $f->page_id }}</div></td>
                <td>{!! $f->isLive() ? '<span class="badge badge-blue">Đăng thật</span>' : ($f->isManual() ? '<span class="badge badge-amber">Đăng tay</span>' : '<span class="badge">Giả lập</span>') !!}</td>
                <td><code>{{ $f->isLive() ? $f->maskedToken() : 'không cần' }}</code></td>
                <td>
                    @if($f->last_checked_at)
                        <span class="badge {{ $f->last_check_status === 'ok' ? 'badge-green' : 'badge-red' }}">{{ $f->last_check_status === 'ok' ? 'OK' : 'Lỗi' }}</span>
                        <div class="small muted">{{ $f->last_checked_at->format('d/m H:i') }} · {{ \Illuminate\Support\Str::limit($f->last_check_message, 60) }}</div>
                    @else <span class="muted">Chưa kiểm tra</span> @endif
                </td>
                <td>{{ $f->published_count }}</td>
                <td>{!! $f->enabled ? '<span class="badge badge-green">Bật</span>' : '<span class="badge">Tắt</span>' !!}</td>
                <td class="actions">
                    @can('providers.manage')
                        <form method="POST" action="{{ route('fanpages.test', $f) }}">@csrf <button class="btn btn-secondary btn-sm">Kiểm tra</button></form>
                        <a class="btn btn-secondary btn-sm" href="{{ route('fanpages.edit', $f) }}">Sửa</a>
                    @endcan
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>
<div class="card">
    <h2>Kết nối fanpage thật</h2>
    <ol class="small">
        <li>Tạo app tại <strong>developers.facebook.com</strong>, thêm sản phẩm Facebook Login.</li>
        <li>Lấy <strong>Page Access Token</strong> (dài hạn) có quyền <code>pages_manage_posts</code>, <code>pages_read_engagement</code>, <code>pages_show_list</code>.</li>
        <li>Thêm fanpage ở chế độ <strong>Đăng thật</strong>, dán Page ID và token, rồi bấm <strong>Kiểm tra</strong>.</li>
        <li>Đăng thật yêu cầu video là file thật: cần cấu hình dịch vụ làm phim AI thật (hiện đang dùng Mock).</li>
    </ol>
</div>
@endsection
