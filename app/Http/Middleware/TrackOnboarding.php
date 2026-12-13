<?php

namespace App\Http\Middleware;

use App\Support\UserGuide;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Ghi nhận lần đầu người dùng mở một số trang để tự đánh dấu mục "Bắt đầu nhanh". */
class TrackOnboarding
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $key = UserGuide::TRACKED_PAGES[$request->route()?->getName() ?? ''] ?? null;
        // Ghi trước khi hiển thị để chính trang đó đã thấy mục được đánh dấu xong
        if ($key && $user && $request->isMethod('GET') && empty(($user->onboarding ?? [])['seen'][$key])) {
            UserGuide::remember($user, ['seen' => [$key => now()->toIso8601String()]]);
        }

        return $next($request);
    }
}
