<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use App\Support\CloudUsage;
use App\Support\VideoStorage;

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
            'storage' => [
                'disk' => VideoStorage::diskName(),
                'cloud' => VideoStorage::isCloud(),
                'bucket' => config('filesystems.disks.'.VideoStorage::diskName().'.bucket'),
                'public_url' => config('filesystems.disks.'.VideoStorage::diskName().'.url'),
                'local_mb' => round(collect(Storage::disk('public')->allFiles('studio'))->sum(fn ($f) => Storage::disk('public')->size($f)) / 1048576, 1),
                'check' => session('storage_check'),
                'media_disk' => (string) config('media.disk'),
                'media_cloud' => VideoStorage::isCloud((string) config('media.disk')),
                'media_local_mb' => round(collect(Storage::disk('local')->allFiles('media'))->sum(fn ($f) => Storage::disk('local')->size($f)) / 1048576, 1),
                'usage' => $this->usage($request->boolean('refresh_usage')),
            ],
        ]);
    }

    /** Kiểm tra kho lưu video: ghi, đọc, xóa 1 file nhỏ. */
    public function testStorage(Request $request)
    {
        Gate::authorize('providers.manage');
        $result = VideoStorage::check();
        AuditLogger::log('video_settings.storage_tested', $request->user()->organization, ['disk' => VideoStorage::diskName(), 'ok' => $result['ok']]);

        return back()->with('storage_check', $result);
    }

    /** Dung lượng đang dùng trên R2; lỗi kết nối thì báo thay vì làm hỏng trang. */
    private function usage(bool $fresh): ?array
    {
        try {
            return CloudUsage::summary($fresh);
        } catch (\Throwable $e) {
            return ['error' => \Illuminate\Support\Str::limit($e->getMessage(), 200)];
        }
    }

    /** Nút "Xem trước" / "Xóa ngay": xóa file video cũ hơn N ngày (1–30) trên kho lưu trữ video. */
    public function prune(Request $request)
    {
        Gate::authorize('providers.manage');
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:'.config('studio.retention_max_days', 30)],
            'mode' => ['required', 'in:preview,delete'],
        ]);
        $preview = $data['mode'] === 'preview';
        Artisan::call('video:prune', ['--days' => (int) $data['days'], '--dry-run' => $preview]);
        $lines = array_values(array_filter(array_map(fn ($l) => trim(str_replace('[Xem trước] ', '', $l)), preg_split('/\R/', Artisan::output()))));
        if (! $preview) {
            CloudUsage::forget();
            AuditLogger::log('video_settings.videos_pruned', $request->user()->organization, ['days' => (int) $data['days'], 'disk' => VideoStorage::diskName(), 'result' => end($lines) ?: '']);
        }

        return back()->with('prune_result', ['preview' => $preview, 'days' => (int) $data['days'], 'lines' => $lines]);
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
