@extends('layouts.app')
@section('title', $fanpage->exists ? 'Sửa fanpage' : 'Thêm fanpage')
@section('content')
<div class="page-head">
    <div><h1>{{ $fanpage->exists ? 'Sửa fanpage' : 'Thêm fanpage' }}</h1></div>
    <a class="btn btn-secondary" href="{{ route('fanpages.index') }}">← Quay lại</a>
</div>
<div class="card" style="max-width:640px">
    <form method="POST" action="{{ $fanpage->exists ? route('fanpages.update', $fanpage) : route('fanpages.store') }}" autocomplete="off">
        @csrf @if($fanpage->exists) @method('PUT') @endif
        <div class="field"><label for="name">Tên fanpage *</label>
            <input id="name" name="name" value="{{ old('name', $fanpage->name) }}" required maxlength="150"></div>
        <div class="field"><label for="page_id">Page ID *</label>
            <input id="page_id" name="page_id" value="{{ old('page_id', $fanpage->page_id) }}" required maxlength="64" placeholder="VD: 1234567890">
            <div class="hint">Xem trong Giới thiệu → Minh bạch trang, hoặc Meta Business Suite.</div></div>
        <div class="field"><label for="mode">Chế độ</label>
            <select id="mode" name="mode">
                @foreach(\App\Models\SocialAccount::MODES as $k => $label)<option value="{{ $k }}" @selected(old('mode', $fanpage->mode) === $k)>{{ $label }}</option>@endforeach
            </select></div>
        <div class="field"><label for="access_token">Page Access Token</label>
            <input id="access_token" name="access_token" type="password" maxlength="1000" autocomplete="new-password"
                placeholder="{{ $fanpage->exists && $fanpage->hasToken() ? 'Đã lưu '.$fanpage->maskedToken().' — để trống nếu không đổi' : 'Dán token (bắt buộc với chế độ đăng thật)' }}">
            <div class="hint">Token được mã hóa khi lưu và không bao giờ hiển thị lại.</div>
            @if($fanpage->exists && $fanpage->hasToken())
                <label class="checkbox"><input type="checkbox" name="clear_token" value="1"> Xóa token đã lưu</label>
            @endif
        </div>
        <div class="field"><label class="checkbox"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $fanpage->enabled ?? true))> Bật fanpage</label></div>
        <button class="btn">Lưu</button>
    </form>
</div>
@endsection
