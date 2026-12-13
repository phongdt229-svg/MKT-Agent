@extends('layouts.app')
@section('title', 'Đổi mật khẩu')
@section('content')
<div class="page-head"><div><h1>Đổi mật khẩu</h1></div></div>
<form class="card" method="POST" action="{{ route('password.change.update') }}" style="max-width:420px">
    @csrf @method('PUT')
    <div class="field"><label for="current_password">Mật khẩu hiện tại</label><input id="current_password" type="password" name="current_password" required autocomplete="current-password"></div>
    <div class="field"><label for="password">Mật khẩu mới (ít nhất 8 ký tự)</label><input id="password" type="password" name="password" required minlength="8" autocomplete="new-password"></div>
    <div class="field"><label for="password_confirmation">Nhập lại mật khẩu mới</label><input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></div>
    <button class="btn">Đổi mật khẩu</button>
</form>
@endsection
