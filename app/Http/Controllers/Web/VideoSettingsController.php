<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

/**
 * Cấu hình làm phim: Admin nhập API key Gemini làm phim của tổ chức trên giao diện.
 * Key được mã hóa trong DB, chỉ hiện 4 ký tự cuối; để trống thì app dùng GEMINI_API_KEY trong .env.
 */
class VideoSettingsController extends Controller
{
    public function show(Request $request)
    {
        Gate::authorize('providers.manage');

        return view('admin.video_settings', [
            'org' => $request->user()->organization,
            'cfg' => config('studio.video.gemini'),
            'driver' => config('studio.video.driver'),
            'envKey' => (bool) config('studio.video.gemini.api_key'),
        ]);
    }

    public function update(Request $request)
    {
        Gate::authorize('providers.manage');
        $org = $request->user()->organization;

        if ($request->boolean('clear')) {
            $org->forceFill([
                'video_api_key' => null, 'video_api_key_last4' => null,
                'video_api_key_checked_at' => null, 'video_api_key_check_status' => null, 'video_api_key_check_message' => null,
            ])->save();
            AuditLogger::log('video_settings.key_cleared', $org);

            return back()->with('success', config('studio.video.gemini.api_key')
                ? 'Đã xóa key riêng. App dùng lại GEMINI_API_KEY trong .env.'
                : 'Đã xóa key riêng. Hiện chưa có key làm phim nào (.env cũng trống).');
        }

        $data = $request->validate([
            'video_api_key' => ['required', 'string', 'min:20', 'max:300', 'regex:/^\S+$/'],
        ], ['video_api_key.regex' => 'API key không được chứa khoảng trắng.'], ['video_api_key' => 'API key']);

        $key = trim($data['video_api_key']);
        $org->forceFill([
            'video_api_key' => $key, 'video_api_key_last4' => mb_substr($key, -4),
            'video_api_key_checked_at' => null, 'video_api_key_check_status' => null, 'video_api_key_check_message' => null,
        ])->save();
        AuditLogger::log('video_settings.key_updated', $org, ['last4' => $org->video_api_key_last4]); // không ghi key

        return back()->with('success', 'Đã lưu API key làm phim (••••'.$org->video_api_key_last4.'). Bấm "Kiểm tra key" để thử kết nối.');
    }

    /** Gọi danh sách model của Gemini (miễn phí, không tạo video) để biết key có dùng được không. */
    public function test(Request $request)
    {
        Gate::authorize('providers.manage');
        $org = $request->user()->organization;
        $key = $org->videoApiKey();
        if (! $key) {
            return back()->with('error', 'Chưa có key để kiểm tra.');
        }

        $base = rtrim(config('studio.video.gemini.base_url'), '/');
        try {
            $res = Http::withHeaders(['x-goog-api-key' => $key])->acceptJson()->timeout(20)->get($base.'/v1beta/models', ['pageSize' => 1]);
            [$ok, $message] = match (true) {
                $res->successful() => [true, 'Key hợp lệ, kết nối Gemini thành công.'],
                in_array($res->status(), [400, 401, 403], true) => [false, 'Key không hợp lệ hoặc không có quyền (HTTP '.$res->status().').'],
                $res->status() === 429 => [false, 'Key đúng nhưng đang bị giới hạn / hết hạn mức (HTTP 429).'],
                default => [false, 'Gemini trả lỗi HTTP '.$res->status().'.'],
            };
        } catch (ConnectionException) {
            [$ok, $message] = [false, 'Không kết nối được tới Gemini API.'];
        }

        if ($org->video_api_key) { // chỉ lưu kết quả cho key riêng của tổ chức
            $org->forceFill([
                'video_api_key_checked_at' => now(), 'video_api_key_check_status' => $ok ? 'ok' : 'failed',
                'video_api_key_check_message' => mb_substr($message, 0, 500),
            ])->save();
        }
        AuditLogger::log('video_settings.key_tested', $org, ['ok' => $ok, 'source' => $org->videoApiKeySource()]);

        return back()->with($ok ? 'success' : 'error', $message.($org->video_api_key ? '' : ' (đang dùng key trong .env)'));
    }
}
