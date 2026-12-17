<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\MediaAsset;
use App\Models\Task;
use App\Services\MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Thư viện file của tổ chức + đính kèm file vào nhiệm vụ. */
class MediaController extends Controller
{
    public function __construct(private MediaService $media) {}

    public function index(Request $request)
    {
        $kind = $request->query('kind');
        $q = trim((string) $request->query('q', ''));
        $query = MediaAsset::with('uploader:id,name', 'campaign:id,name')->latest('id');
        if ($kind && array_key_exists($kind, MediaAsset::KINDS)) {
            $query->where('kind', $kind);
        }
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('title', 'like', "%{$q}%")->orWhere('original_name', 'like', "%{$q}%"));
        }
        if ($campaign = $request->integer('campaign_id')) {
            $query->where('campaign_id', $campaign);
        }

        return view('media.index', [
            'assets' => $query->paginate(24)->withQueryString(),
            'kind' => $kind, 'q' => $q,
            'campaigns' => Campaign::orderBy('name')->get(['id', 'name']),
            'counts' => MediaAsset::selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind'),
            'canUpload' => $request->user()->hasPermission('media.manage'),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->hasPermission('media.manage'), 403);
        $data = $this->validateUpload($request);
        $assets = $this->saveAll($request, $data);

        return back()->with('success', 'Đã tải lên '.count($assets).' file.');
    }

    /** Đính kèm file vào nhiệm vụ (người được sửa / cập nhật nhiệm vụ). */
    public function attachToTask(Request $request, Task $task)
    {
        Gate::authorize('comment', $task);
        $user = $request->user();
        abort_unless($user->hasPermission('media.manage') || $user->can('update', $task), 403, 'Bạn không có quyền đính kèm file vào nhiệm vụ này.');
        $data = $this->validateUpload($request);
        $assets = $this->saveAll($request, $data + ['attach_to' => $task, 'campaign_id' => $task->campaign_id]);
        $task->histories()->create([
            'user_id' => $request->user()->id, 'field' => 'attachments',
            'new_value' => mb_substr(collect($assets)->pluck('original_name')->implode(', '), 0, 1000),
        ]);

        return redirect()->route('tasks.show', $task)->with('success', 'Đã đính kèm '.count($assets).' file.');
    }

    /** Xem/tải file: chỉ người đã đăng nhập cùng tổ chức (route model binding đã lọc theo tổ chức). */
    public function file(Request $request, MediaAsset $media)
    {
        abort_unless($media->exists(), 404);
        if ($media->onCloud()) {
            // Tải thẳng từ R2 bằng link ký tạm: server không tốn băng thông, file không có link công khai cố định
            return redirect()->away($media->temporaryUrl($request->boolean('download')));
        }
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600'];
        $inline = in_array($media->kind, ['image', 'video'], true) && ! $request->boolean('download');
        if ($inline) {
            // BinaryFileResponse hỗ trợ Range (tua video)
            return response()->file($media->absolutePath(), $headers + ['Content-Type' => $media->mime, 'Content-Security-Policy' => "default-src 'none'"]);
        }

        return response()->download($media->absolutePath(), $media->original_name, $headers);
    }

    public function update(Request $request, MediaAsset $media)
    {
        abort_unless($request->user()->hasPermission('media.manage'), 403);
        $org = $request->user()->organization_id;
        $data = $request->validate([
            'title' => 'nullable|string|max:200',
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('organization_id', $org)],
        ]);
        $media->update(['title' => $data['title'] ?? null, 'campaign_id' => $data['campaign_id'] ?? null]);

        return back()->with('success', 'Đã cập nhật thông tin file.');
    }

    public function destroy(Request $request, MediaAsset $media)
    {
        $this->media->delete($media, $request->user());

        return back()->with('success', 'Đã xóa file.');
    }

    /** Danh sách ảnh/video dạng JSON cho ô chọn file (bài đăng, cảnh video). */
    public function picker(Request $request)
    {
        $kind = $request->query('kind', 'image');
        abort_unless(array_key_exists($kind, MediaAsset::KINDS), 422);

        return MediaAsset::where('kind', $kind)->latest('id')->limit(60)->get()
            ->map(fn (MediaAsset $a) => ['id' => $a->id, 'name' => $a->displayName(), 'url' => $a->url(), 'size' => $a->humanSize()]);
    }

    private function validateUpload(Request $request): array
    {
        $org = $request->user()->organization_id;

        return $request->validate([
            'files' => 'required|array|min:1|max:'.config('media.max_files_per_upload'),
            'files.*' => MediaService::rules(),
            'title' => 'nullable|string|max:200',
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('organization_id', $org)],
        ], [
            'files.*.extensions' => 'File :attribute không thuộc loại cho phép (ảnh JPG/PNG/WEBP/GIF, video MP4/MOV/WEBM, tài liệu PDF/Word/Excel/PowerPoint/TXT/CSV).',
            'files.*.max' => 'File :attribute vượt dung lượng cho phép.',
            'files.*.uploaded' => 'Tải file :attribute thất bại (có thể vượt giới hạn upload của máy chủ).',
        ], ['files' => 'file', 'files.*' => 'tải lên']);
    }

    /** @return MediaAsset[] */
    private function saveAll(Request $request, array $data): array
    {
        $files = $request->file('files', []);

        return array_map(fn ($file) => $this->media->store($file, $request->user(), [
            'title' => count($files) === 1 ? ($data['title'] ?? null) : null,
            'campaign_id' => $data['campaign_id'] ?? null,
            'attach_to' => $data['attach_to'] ?? null,
        ]), $files);
    }
}
