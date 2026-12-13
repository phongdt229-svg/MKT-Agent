<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Passwords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password as Broker;
use Illuminate\Validation\Rules\Password;

/** Tự đổi mật khẩu và đặt lại mật khẩu qua email. */
class PasswordController extends Controller
{
    private const FIELDS = ['current_password' => 'mật khẩu hiện tại', 'password' => 'mật khẩu mới'];

    public function edit()
    {
        return view('auth.change-password');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)],
        ], [], self::FIELDS);
        Passwords::set($request->user(), $data['password'], $request->session()->getId());
        $request->session()->regenerate();
        AuditLogger::log('auth.password_changed', $request->user());

        return redirect()->route('password.change')->with('success', 'Đã đổi mật khẩu. Các thiết bị khác đã được đăng xuất.');
    }

    public function forgot()
    {
        return view('auth.forgot-password', ['canSend' => self::canSendMail()]);
    }

    public function sendLink(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        if (self::canSendMail()) {
            Broker::sendResetLink($request->only('email') + ['is_active' => true]);
        }

        // cùng một câu trả lời dù email có tồn tại hay không
        return back()->with('status', 'Nếu email thuộc một tài khoản đang hoạt động, liên kết đặt lại mật khẩu đã được gửi.');
    }

    public function reset(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [], self::FIELDS);

        $status = Broker::reset(
            $request->only('email', 'password', 'password_confirmation', 'token') + ['is_active' => true],
            function (User $user, string $password) {
                Passwords::set($user, $password);
                AuditLogger::log('auth.password_reset', $user);
            },
        );

        if ($status !== Broker::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'Liên kết không hợp lệ hoặc đã hết hạn. Hãy yêu cầu liên kết mới.']);
        }

        return redirect()->route('login')->with('status', 'Đã đặt mật khẩu mới. Mời bạn đăng nhập.');
    }

    /** Mailer "log" / "array" không gửi được thư tới người dùng. */
    private static function canSendMail(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array'], true);
    }
}
