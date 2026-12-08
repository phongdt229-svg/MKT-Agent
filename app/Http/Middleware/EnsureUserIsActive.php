<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && (! $user->is_active || ! $user->organization_id)) {
            if ($request->expectsJson()) {
                abort(403, 'Tài khoản đã bị vô hiệu hóa.');
            }
            Auth::guard('web')->logout();

            return redirect()->route('login')->withErrors(['email' => 'Tài khoản đã bị vô hiệu hóa.']);
        }

        return $next($request);
    }
}
