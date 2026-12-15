@extends('layouts.app')
@section('title', 'Chuyển dữ liệu')
@section('content')
<div class="page-head">
    <div>
        <h1>🔄 Chuyển dữ liệu</h1>
        <p class="muted">Chuyển dữ liệu cấu hình giữa các máy (VD từ máy local lên production) bằng file JSON. File <strong>không chứa</strong> API key, token, mật khẩu hay khách tiềm năng. Khi nhập, dữ liệu trùng tên / mã được cập nhật, dữ liệu mới được thêm, <strong>không xóa gì</strong>.</p>
    </div>
</div>

@if($preview)
    <div class="card" id="preview">
        <h2>Xem trước khi nhập</h2>
        <p class="small muted">File xuất từ {{ $preview['source'] ?: 'không rõ' }}@if($preview['exported_at']) lúc {{ \Illuminate\Support\Carbon::parse($preview['exported_at'])->setTimezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}@endif. Chưa có gì được lưu.</p>
        @if(empty($preview['result']))
            <p class="empty">File không có dữ liệu nào để nhập.</p>
        @else
        <form method="POST" action="{{ route('admin.data_transfer.import') }}" onsubmit="return confirm('Nhập các dữ liệu đã chọn vào hệ thống này?')">
            @csrf <input type="hidden" name="token" value="{{ $preview['token'] }}">
            <div class="table-wrap"><table>
                <thead><tr><th></th><th>Dữ liệu</th><th class="num">Thêm mới</th><th class="num">Cập nhật</th><th class="num">Bỏ qua</th><th>Lưu ý</th></tr></thead>
                <tbody>
                @foreach($preview['result'] as $key => $r)
                    <tr>
                        <td><input type="checkbox" name="sections[]" value="{{ $key }}" checked aria-label="Nhập {{ $r['label'] }}"></td>
                        <td><strong>{{ $r['label'] }}</strong></td>
                        <td class="num">{{ $r['create'] }}</td><td class="num">{{ $r['update'] }}</td><td class="num">{{ $r['skip'] }}</td>
                        <td class="small">{{ implode(' ', $r['notes']) ?: '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <p class="small muted">Agent đã có: giữ nguyên AI Provider của máy này, cấu hình đổi thì tăng phiên bản. Fanpage đã có: chỉ đổi tên, giữ token.</p>
            <button class="btn">✅ Xác nhận nhập</button>
            <a class="btn btn-secondary" href="{{ route('admin.data_transfer') }}">Hủy</a>
        </form>
        @endif
    </div>
@endif

<div class="grid grid-2">
    <form method="POST" action="{{ route('admin.data_transfer.export') }}" class="card">
        @csrf
        <h2>⬇ Xuất dữ liệu</h2>
        <p class="small muted">Tải về file JSON để nhập ở máy khác.</p>
        @foreach($sections as $key => $label)
            <label class="checkbox"><input type="checkbox" name="sections[]" value="{{ $key }}" checked> {{ $label }}</label>
        @endforeach
        <button class="btn" style="margin-top:10px">Tải file JSON</button>
    </form>

    <form method="POST" action="{{ route('admin.data_transfer.preview') }}" enctype="multipart/form-data" class="card">
        @csrf
        <h2>⬆ Nhập dữ liệu</h2>
        <p class="small muted">Chọn file JSON đã xuất. Bước tiếp theo sẽ cho xem trước số dữ liệu thêm / cập nhật, bấm xác nhận mới lưu.</p>
        <div class="field"><input type="file" name="file" accept=".json,application/json" required aria-label="File dữ liệu"></div>
        <button class="btn btn-secondary">Xem trước</button>
    </form>
</div>

<div class="card">
    <h2>Chuyển toàn bộ (lần đầu đưa lên server)</h2>
    <p class="small">Muốn chuyển <strong>tất cả</strong> (người dùng, video, AI Run, file đã tải lên…) thì dùng lệnh trên máy chủ:</p>
    <pre class="code">php artisan data:export-full          # máy nguồn: tạo file zip trong storage/app/exports
php artisan data:import-full gói.zip  # máy đích: sao lưu trước rồi GHI ĐÈ toàn bộ database</pre>
    <p class="small muted">Xem hướng dẫn trong docs/DEPLOYMENT.md.</p>
</div>
@endsection
