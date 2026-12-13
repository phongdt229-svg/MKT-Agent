<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="login-wrap">
    <div class="card login-card">
        <h1 class="login-logo">@include('partials.logo', ['size' => 52, 'tagline' => true])<span class="sr-only">{{ config('app.name') }}</span></h1>
        <p class="muted">Đăng nhập để tiếp tục</p>
        @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ url('/login') }}">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Mật khẩu</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <div class="field"><label class="checkbox"><input type="checkbox" name="remember" value="1"> Ghi nhớ đăng nhập</label></div>
            <button class="btn" style="width:100%">Đăng nhập</button>
        </form>
        <p class="small"><a href="{{ route('password.request') }}">Quên mật khẩu?</a></p>
    </div>
</div>
</body>
</html>
