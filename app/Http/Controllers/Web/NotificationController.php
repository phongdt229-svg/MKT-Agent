<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Chuông thông báo nội bộ: danh sách, mở (đánh dấu đã đọc rồi chuyển tới nơi liên quan), đọc hết. */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';
        $query = $filter === 'unread' ? $request->user()->unreadNotifications() : $request->user()->notifications();

        return view('notifications.index', [
            'notifications' => $query->paginate(25)->withQueryString(),
            'filter' => $filter,
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function open(Request $request, string $id)
    {
        $n = $request->user()->notifications()->findOrFail($id);
        $n->markAsRead();
        $url = $n->data['url'] ?? null;

        // Chỉ chuyển hướng trong chính ứng dụng
        return $url && str_starts_with($url, url('/')) ? redirect()->to($url) : redirect()->route('notifications.index');
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Đã đánh dấu tất cả thông báo là đã đọc.');
    }

    /** Dùng cho chuông trên thanh trên cùng (tự cập nhật mỗi 60 giây). */
    public function summary(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'latest' => $user->notifications()->limit(6)->get()->map(fn ($n) => [
                'id' => $n->id, 'icon' => $n->data['icon'] ?? '🔔', 'title' => $n->data['title'] ?? '',
                'body' => $n->data['body'] ?? '', 'read' => $n->read_at !== null, 'ago' => $n->created_at->diffForHumans(),
                'open' => route('notifications.open', $n->id),
            ]),
        ]);
    }
}
