<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Passwords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Người dùng/vai trò và Audit Log. */
class AdminController extends Controller
{
    public function users(Request $request)
    {
        Gate::authorize('users.manage');

        return view('admin.users', [
            'users' => User::where('organization_id', $request->user()->organization_id)->orderBy('name')->get(),
            'roles' => config('rbac.roles'),
        ]);
    }

    public function storeUser(Request $request)
    {
        Gate::authorize('users.manage');
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:users,email',
            'role' => ['required', Rule::in(array_keys(config('rbac.roles')))],
            'password' => ['required', Password::min(8)],
        ]);
        $user = User::create($data + ['organization_id' => $request->user()->organization_id, 'is_active' => true]);
        AuditLogger::log('user.created', $user, ['role' => $user->role]);

        return back()->with('success', 'Đã tạo người dùng.');
    }

    public function updateUser(Request $request, User $user)
    {
        Gate::authorize('users.manage');
        abort_unless($user->organization_id === $request->user()->organization_id, 404);
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(config('rbac.roles')))],
            'is_active' => 'required|boolean',
        ]);
        if ($user->id === $request->user()->id && (! $data['is_active'] || $data['role'] !== 'admin')) {
            return back()->with('error', 'Không thể tự hạ quyền hoặc vô hiệu hóa chính mình.');
        }
        $old = $user->only('role', 'is_active');
        $user->update($data);
        AuditLogger::log('user.role_changed', $user, ['from' => $old, 'to' => $data]);

        return back()->with('success', 'Đã cập nhật người dùng.');
    }

    public function resetPassword(Request $request, User $user)
    {
        Gate::authorize('users.manage');
        abort_unless($user->organization_id === $request->user()->organization_id, 404);
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Hãy dùng trang Đổi mật khẩu cho tài khoản của chính bạn.');
        }
        $data = $request->validate(['password' => ['required', Password::min(8)]], [], ['password' => 'mật khẩu tạm']);
        Passwords::set($user, $data['password']);
        AuditLogger::log('user.password_reset', $user);

        return back()->with('success', 'Đã đặt mật khẩu tạm cho '.$user->name.'.');
    }

    public function audit(Request $request)
    {
        Gate::authorize('audit.view');
        $query = AuditLog::with('actor:id,name')->latest('id');
        if ($action = $request->query('action')) {
            $query->where('action', 'like', $action.'%');
        }

        return view('admin.audit', ['logs' => $query->paginate(30)->withQueryString()]);
    }
}
