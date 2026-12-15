<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\DataTransfer\ConfigTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Chuyển dữ liệu cấu hình giữa các máy (VD local → production) bằng file JSON. Chỉ Admin.
 * Nhập 2 bước: tải file → xem trước (không lưu) → xác nhận mới thêm / cập nhật. Không xóa dữ liệu đang có.
 */
class DataTransferController extends Controller
{
    private const DIR = 'imports';

    public function __construct(private ConfigTransfer $transfer) {}

    public function index(Request $request)
    {
        Gate::authorize('users.manage');

        return view('admin.data_transfer', ['sections' => ConfigTransfer::SECTIONS, 'preview' => null]);
    }

    public function export(Request $request)
    {
        Gate::authorize('users.manage');
        $data = $request->validate([
            'sections' => 'required|array|min:1',
            'sections.*' => [Rule::in(array_keys(ConfigTransfer::SECTIONS))],
        ], [], ['sections' => 'dữ liệu cần xuất']);

        $payload = $this->transfer->export($request->user()->organization_id, $data['sections']);
        AuditLogger::log('data.config_exported', $request->user()->organization, ['sections' => $data['sections']]);
        $name = 'mkt-agent-config-'.now('Asia/Ho_Chi_Minh')->format('Ymd-His').'.json';

        return response()->streamDownload(
            fn () => print(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            $name, ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    /** Bước 1: tải file lên, lưu tạm, hiện xem trước. */
    public function preview(Request $request)
    {
        Gate::authorize('users.manage');
        $request->validate(['file' => 'required|file|max:10240'], [], ['file' => 'file dữ liệu']);

        try {
            $data = ConfigTransfer::decode((string) file_get_contents($request->file('file')->getRealPath()));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $this->pruneAbandoned();
        $token = Str::uuid()->toString();
        Storage::disk('local')->put(self::DIR."/{$request->user()->id}-{$token}.json", json_encode($data));
        $sections = array_values(array_intersect(array_keys(ConfigTransfer::SECTIONS), array_keys($data['sections'])));

        return view('admin.data_transfer', [
            'sections' => ConfigTransfer::SECTIONS,
            'preview' => [
                'token' => $token,
                'source' => $data['source'] ?? null,
                'exported_at' => $data['exported_at'] ?? null,
                'result' => $this->transfer->preview($request->user(), $data, $sections),
            ],
        ]);
    }

    /** Bước 2: xác nhận nhập các phần đã chọn. */
    public function import(Request $request)
    {
        Gate::authorize('users.manage');
        $input = $request->validate([
            'token' => 'required|uuid',
            'sections' => 'required|array|min:1',
            'sections.*' => [Rule::in(array_keys(ConfigTransfer::SECTIONS))],
        ], [], ['sections' => 'dữ liệu cần nhập']);

        $path = self::DIR."/{$request->user()->id}-{$input['token']}.json"; // file gắn với người tải lên
        if (! Storage::disk('local')->exists($path)) {
            return redirect()->route('admin.data_transfer')->with('error', 'Phiên nhập đã hết hạn, hãy tải file lên lại.');
        }
        $data = json_decode(Storage::disk('local')->get($path), true);
        $result = $this->transfer->import($request->user(), $data, $input['sections']);
        Storage::disk('local')->delete($path);

        $summary = collect($result)->map(fn ($r) => "{$r['label']}: +{$r['create']} mới, {$r['update']} cập nhật".($r['skip'] ? ", bỏ qua {$r['skip']}" : ''))->implode(' · ');
        $notes = collect($result)->pluck('notes')->flatten()->implode(' ');

        return redirect()->route('admin.data_transfer')->with('success', 'Đã nhập. '.$summary)->with($notes ? 'error' : 'info', $notes ?: null);
    }

    /** Bản xem trước bỏ dở (không bấm nhập) quá 1 ngày thì xóa, tránh để dữ liệu cấu hình nằm lại trên đĩa. */
    private function pruneAbandoned(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files(self::DIR) as $file) {
            if ($disk->lastModified($file) < now()->subDay()->getTimestamp()) {
                $disk->delete($file);
            }
        }
    }
}
