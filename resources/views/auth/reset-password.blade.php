<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Đặt mật khẩu mới · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="login-wrap">
    <div class="card login-card">
        <h1 class="login-logo">@include('partials.logo', ['size' => 52, 'tagline' => true])<span class="sr-only">{{ config('app.name') }}</span></h1>
        <p class="muted">Đặt mật khẩu mới</p>
        @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username"></div>
            <div class="field"><label for="password">Mật khẩu mới (ít nhất 8 ký tự)</label><input id="password" type="password" name="password" required minlength="8" autocomplete="new-password"></div>
            <div class="field"><label for="password_confirmation">Nhập lại mật khẩu mới</label><input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></div>
            <button class="btn" style="width:100%">Lưu mật khẩu</button>
        </form>
        <p class="small"><a href="{{ route('login') }}">← Quay lại đăng nhập</a></p>
    </div>
</div>
</body>
</html>
