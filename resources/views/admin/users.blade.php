@extends('layouts.app')
@section('title', 'Người dùng')
@section('content')
<div class="page-head"><div><h1>Người dùng & vai trò</h1></div></div>

<div class="card table-wrap">
    <table>
        <thead><tr><th>Tên</th><th>Email</th><th>Vai trò / trạng thái</th></tr></thead>
        <tbody>
        @foreach($users as $u)
            <tr>
                <td>{{ $u->name }}</td>
                <td>{{ $u->email }}</td>
                <td>
                    <form class="inline-form" method="POST" action="{{ route('admin.users.update', $u) }}">
                        @csrf @method('PATCH')
                        <label class="d-none" for="role-{{ $u->id }}">Vai trò</label>
                        <select id="role-{{ $u->id }}" name="role">@foreach($roles as $k => $r)<option value="{{ $k }}" @selected($u->role === $k)>{{ $r['label'] }}</option>@endforeach</select>
                        <label class="d-none" for="active-{{ $u->id }}">Trạng thái</label>
                        <select id="active-{{ $u->id }}" name="is_active"><option value="1" @selected($u->is_active)>Hoạt động</option><option value="0" @selected(! $u->is_active)>Vô hiệu hóa</option></select>
                        <button class="btn btn-secondary btn-sm">Lưu</button>
                    </form>
                    @if($u->id !== auth()->id())
                        <form class="inline-form" method="POST" action="{{ route('admin.users.password', $u) }}" autocomplete="off">
                            @csrf @method('PATCH')
                            <label class="sr-only" for="pw-{{ $u->id }}">Mật khẩu tạm cho {{ $u->name }}</label>
                            <input id="pw-{{ $u->id }}" type="password" name="password" required minlength="8" placeholder="Mật khẩu tạm mới" autocomplete="new-password">
                            <button class="btn btn-secondary btn-sm">Đặt lại mật khẩu</button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>

<form class="card" method="POST" action="{{ route('admin.users.store') }}" autocomplete="off">
    @csrf
    <h2>Thêm người dùng</h2>
    <div class="grid grid-4">
        <div class="field"><label for="name">Họ tên</label><input id="name" type="text" name="name" value="{{ old('name') }}" required></div>
        <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required></div>
        <div class="field"><label for="role">Vai trò</label><select id="role" name="role">@foreach($roles as $k => $r)<option value="{{ $k }}" @selected(old('role', 'marketer') === $k)>{{ $r['label'] }}</option>@endforeach</select></div>
        <div class="field"><label for="password">Mật khẩu tạm</label><input id="password" type="password" name="password" required minlength="8" autocomplete="new-password"></div>
    </div>
    <button class="btn">Tạo</button>
</form>

<div class="card">
    <h2>Ma trận quyền</h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Quyền</th>@foreach($roles as $r)<th>{{ $r['label'] }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach(config('rbac.permissions') as $perm => $label)
            <tr><td>{{ $label }}<div class="small muted"><code>{{ $perm }}</code></div></td>
                @foreach($roles as $r)<td>{{ in_array('*', $r['permissions']) || in_array($perm, $r['permissions']) ? '✓ Có' : '—' }}</td>@endforeach</tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
@endsection
