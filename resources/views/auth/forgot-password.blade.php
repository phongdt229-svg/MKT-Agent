<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Quên mật khẩu · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="login-wrap">
    <div class="card login-card">
        <h1 class="login-logo">@include('partials.logo', ['size' => 52, 'tagline' => true])<span class="sr-only">{{ config('app.name') }}</span></h1>
        <p class="muted">Quên mật khẩu</p>
        @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
        @if($canSend)
            <form method="POST" action="{{ route('password.email') }}">
                @csrf
                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
                </div>
                <button class="btn" style="width:100%">Gửi liên kết đặt lại</button>
            </form>
        @else
            <p>Hệ thống chưa cấu hình gửi email. Hãy nhờ <strong>Admin</strong> đặt mật khẩu tạm cho bạn ở mục <em>Người dùng</em>.</p>
        @endif
        <p class="small"><a href="{{ route('login') }}">← Quay lại đăng nhập</a></p>
    </div>
</div>
</body>
</html>
