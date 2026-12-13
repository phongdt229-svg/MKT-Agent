<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\UserGuide;
use Illuminate\Http\Request;

class HelpController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return view('help.index', [
            'chapters' => UserGuide::chaptersFor($user),
            'faq' => UserGuide::faq(),
            'roles' => UserGuide::roles(),
            'checklist' => UserGuide::checklist($user),
        ]);
    }

    /** Ẩn / hiện lại khung "Bắt đầu nhanh" trên Dashboard. */
    public function checklist(Request $request)
    {
        $show = $request->boolean('show');
        UserGuide::remember($request->user(), ['dismissed_at' => $show ? null : now()->toIso8601String()]);

        return back()->with('success', $show ? 'Đã hiện lại "Bắt đầu nhanh" trên Dashboard.' : 'Đã ẩn "Bắt đầu nhanh". Có thể bật lại trong Hướng dẫn sử dụng.');
    }

    /** Tour đã xem xong hoặc bị bỏ qua — không tự mở lại nữa. */
    public function tour(Request $request)
    {
        UserGuide::remember($request->user(), ['tour_done_at' => now()->toIso8601String()]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }
}
