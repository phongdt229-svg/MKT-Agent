<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\MediaAsset;
use App\Services\MediaService;
use App\Models\SocialAccount;
use App\Models\VideoProject;
use App\Services\ApprovalService;
use App\Services\Studio\ScriptNormalizer;
use App\Services\Studio\StudioService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Services\AuditLogger;
use App\Support\VideoStorage;
use Illuminate\Validation\Rule;

/**
 * Phòng sản xuất video: Biên kịch AI → Đạo diễn phim AI → Phê duyệt → Quản lý Fanpage.
 */
class StudioController extends Controller
{
    public function __construct(private StudioService $studio, private ApprovalService $approvals) {}

    public function index(Request $request)
    {
        $this->authorizeView($request);
        $status = $request->query('status');

        $query = VideoProject::with('campaign:id,name', 'socialAccount:id,name,mode', 'requester:id,name')->latest('id');
        if ($status && array_key_exists($status, VideoProject::STATUSES)) {
            $query->where('status', $status);
        }

        return view('studio.index', [
            'projects' => $query->paginate(15)->withQueryString(),
            'status' => $status,
            'campaigns' => Campaign::whereNotIn('status', ['archived', 'completed'])->orderBy('name')->get(['id', 'name']),
            'fanpages' => SocialAccount::where('enabled', true)->orderBy('name')->get(),
            'templates' => \App\Models\VideoTemplate::orderBy('name')->get(),
            'counts' => VideoProject::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->hasPermission('studio.produce'), 403);
        $org = $request->user()->organization_id;
        $data = $request->validate([
            'title' => 'required|string|max:200',
            'brief' => 'required|string|max:5000',
            'tone' => 'nullable|string|max:100',
            'duration_seconds' => ['required', 'integer', Rule::in(config('studio.durations'))],
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('organization_id', $org)],
            'social_account_id' => ['nullable', 'integer', Rule::exists('social_accounts', 'id')->where('organization_id', $org)->where('enabled', true)],
            'auto_render' => 'nullable|boolean',
            'scheduled_at' => 'nullable|date_format:Y-m-d\\TH:i',
        ], [], [
            'title' => 'tên video', 'brief' => 'nội dung yêu cầu', 'duration_seconds' => 'thời lượng', 'social_account_id' => 'fanpage', 'scheduled_at' => 'giờ đăng',
        ]);
        $data['auto_render'] = $request->boolean('auto_render');
        $data['scheduled_at'] = self::localTime($data['scheduled_at'] ?? null);
        if ($data['scheduled_at'] && $data['scheduled_at']->isPast()) {
            return back()->withInput()->withErrors(['scheduled_at' => 'Giờ đăng phải ở tương lai.']);
        }

        $project = $this->studio->create($request->user(), $data);

        return redirect()->route('studio.show', $project)->with('success', 'Đã giao cho Biên kịch AI viết kịch bản.');
    }

    public function show(Request $request, VideoProject $video)
    {
        $this->authorizeView($request);
        $video->load('campaign:id,name', 'socialAccount', 'requester:id,name', 'runs');

        return view('studio.show', [
            'video' => $video,
            'approval' => $video->latestApproval()?->load('events.actor:id,name', 'decider:id,name'),
            'fanpages' => SocialAccount::where('enabled', true)->orderBy('name')->get(),
            'videoAssets' => $request->user()->hasPermission('studio.produce') && $video->canRender()
                ? MediaAsset::where('kind', 'video')->latest('id')->limit(50)->get(['id', 'title', 'original_name', 'duration', 'size'])
                : collect(),
        ]);
    }

    public function edit(Request $request, VideoProject $video)
    {
        abort_unless($request->user()->hasPermission('studio.produce'), 403);
        abort_unless($video->isEditable(), 409, 'Video không ở trạng thái cho phép sửa.');

        return view('studio.edit', [
            'video' => $video,
            'fanpages' => SocialAccount::where('enabled', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, VideoProject $video)
    {
        abort_unless($request->user()->hasPermission('studio.produce'), 403);
        $org = $request->user()->organization_id;
        $data = $request->validate([
            'title' => 'nullable|string|max:200',
            'logline' => 'nullable|string|max:500',
            'music' => 'nullable|string|max:300',
            'call_to_action' => 'nullable|string|max:300',
            'caption' => 'required|string|max:2200',
            'hashtags' => 'nullable|string|max:1000',
            'scenes' => 'required|array|min:1|max:'.config('studio.max_scenes'),
            'scenes.*.duration_seconds' => 'nullable|integer|min:2|max:15',
            'scenes.*.visual' => 'nullable|string|max:1000',
            'scenes.*.video_prompt' => 'nullable|string|max:1500',
            'scenes.*.voiceover' => 'nullable|string|max:1000',
            'scenes.*.on_screen_text' => 'nullable|string|max:200',
            'scenes.*.remove' => 'nullable',
            'social_account_id' => ['nullable', 'integer', Rule::exists('social_accounts', 'id')->where('organization_id', $org)->where('enabled', true)],
            'note' => 'nullable|string|max:1000',
        ]);

        $content = [
            'title' => $data['title'] ?? '',
            'logline' => $data['logline'] ?? '',
            'music' => $data['music'] ?? '',
            'call_to_action' => $data['call_to_action'] ?? '',
            'notes' => $video->script['notes'] ?? [],
            'caption' => $data['caption'],
            'hashtags' => ScriptNormalizer::hashtags($data['hashtags'] ?? ''),
            'scenes' => collect($data['scenes'])->reject(fn ($s) => ! empty($s['remove']))->values()->all(),
        ];

        if (array_key_exists('social_account_id', $data)) {
            $video->update(['social_account_id' => $data['social_account_id']]);
        }
        $video = $this->studio->saveHumanScript($video, $request->user(), $content, $data['note'] ?? null);

        $message = $video->hasVideo()
            ? 'Đã lưu phiên bản mới của caption/kịch bản.'
            : 'Đã lưu kịch bản mới. Cảnh quay thay đổi nên cần bấm "Làm phim" lại.';

        return redirect()->route('studio.show', $video)->with('success', $message);
    }

    /** Đặt / đổi / bỏ giờ đăng, hoặc đăng ngay video đã duyệt đang chờ giờ. */
    public function schedule(Request $request, VideoProject $video)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('studio.produce') || $user->hasPermission('approvals.decide'), 403);
        $data = $request->validate([
            'action' => 'required|in:set,clear,now',
            'scheduled_at' => 'required_if:action,set|nullable|date_format:Y-m-d\\TH:i',
        ], [], ['scheduled_at' => 'giờ đăng']);

        $this->studio->schedule($video, $user, $data['action'] === 'set' ? self::localTime($data['scheduled_at']) : null, $data['action'] === 'now');
        $message = match ($data['action']) {
            'now' => 'Đang đăng video lên fanpage…',
            'clear' => 'Đã bỏ hẹn giờ: video sẽ đăng ngay khi được duyệt.',
            default => 'Đã hẹn giờ đăng lúc '.self::localTime($data['scheduled_at'])->setTimezone(self::TZ)->format('H:i d/m/Y').'.',
        };

        return redirect()->route('studio.show', $video)->with('success', $message);
    }

    private const TZ = 'Asia/Ho_Chi_Minh';

    /** Giờ người dùng nhập (giờ Việt Nam, ô datetime-local) → thời điểm lưu DB (UTC). */
    private static function localTime(?string $value): ?\Carbon\CarbonImmutable
    {
        return $value ? \Carbon\CarbonImmutable::createFromFormat('Y-m-d\\TH:i', $value, self::TZ)->utc() : null;
    }

    public function rewrite(Request $request, VideoProject $video)
    {
        abort_unless($request->user()->hasPermission('studio.produce'), 403);
        $data = $request->validate(['feedback' => 'required|string|max:2000'], [], ['feedback' => 'yêu cầu chỉnh sửa']);
        $this->studio->requestScript($video, $request->user(), $data['feedback']);

        return redirect()->route('studio.show', $video)->with('success', 'Đã giao Biên kịch AI viết lại kịch bản.');
    }

    public function render(Request $request, VideoProject $video)
    {
        abort_unless($request->user()->hasPermission('studio.produce'), 403);
        $this->studio->startRender($video, $request->user());

        return redirect()->route('studio.show', $video)->with('success', 'Đạo diễn phim AI đã bắt đầu làm phim.');
    }

    /** Gắn clip tự làm cho 1 cảnh: upload file mới hoặc chọn video có sẵn trong thư viện. */
    public function uploadClip(Request $request, VideoProject $video, int $scene)
    {
        abort_unless($request->user()->hasPermission('studio.produce'), 403);
        $org = $request->user()->organization_id;
        $data = $request->validate([
            'clip' => ['required_without:media_id', 'nullable', ...MediaService::rules('video')],
            'media_id' => ['required_without:clip', 'nullable', 'integer', Rule::exists('media_assets', 'id')->where('organization_id', $org)->where('kind', 'video')],
        ], [
            'clip.required_without' => 'Hãy chọn file video hoặc một video trong thư viện.',
            'clip.extensions' => 'Clip phải là video MP4, MOV, WEBM hoặc M4V.',
            'clip.max' => 'Clip vượt dung lượng tối đa '.round(config('media.max_kb.video') / 1024).' MB.',
            'clip.uploaded' => 'Tải clip thất bại (có thể vượt giới hạn upload của máy chủ).',
        ], ['clip' => 'clip', 'media_id' => 'video trong thư viện']);

        $source = $request->hasFile('clip') ? $request->file('clip') : MediaAsset::findOrFail($data['media_id']);
        $this->studio->attachClip($video, $request->user(), $scene - 1, $source);

        return redirect()->to(route('studio.show', $video).'#own-clips')->with('success', 'Đã gắn clip cho cảnh '.$scene.'.');
    }

    public function finishClips(Request $request, VideoProject $video)
    {
        abort_unless($request->user()->hasPermission('studio.produce'), 403);
        $video = $this->studio->finishClips($video, $request->user());
        $note = $video->video_clips['merge_note'] ?? null;

        return redirect()->route('studio.show', $video)->with('success', 'Đã ghép clip và gửi người phê duyệt.'.($note ? ' Lưu ý: '.$note : ''));
    }

    public function decide(Request $request, VideoProject $video)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(ApprovalService::ACTIONS)],
            'comment' => 'nullable|string|max:5000',
        ]);
        $approval = $video->latestApproval();
        abort_unless($approval, 404);

        $user = $request->user();
        if ($data['action'] === 'comment') {
            abort_unless($user->hasPermission('approvals.decide') || (int) $approval->requested_by === $user->id, 403);
        }
        $this->approvals->decide($approval, $user, $data['action'], $data['comment'] ?? null);

        $messages = [
            'approve' => 'Đã duyệt. Quản lý Fanpage đang đăng video lên fanpage.',
            'reject' => 'Đã từ chối video.',
            'request_changes' => 'Đã yêu cầu chỉnh sửa. Người tạo có thể sửa tay hoặc nhờ AI viết lại.',
            'comment' => 'Đã gửi nhận xét.',
        ];

        return redirect()->route('studio.show', $video)->with('success', $messages[$data['action']]);
    }

    public function retryPublish(Request $request, VideoProject $video)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('approvals.decide') || $user->hasPermission('studio.produce'), 403);
        $this->studio->retryPublish($video, $user);

        return redirect()->route('studio.show', $video)->with('success', 'Đang thử đăng lại lên fanpage.');
    }

    /** Tải video đã ghép về máy. Kho đám mây: chuyển tới link ký tạm 10 phút (tải thẳng từ R2, server không tốn băng thông). */
    public function download(Request $request, VideoProject $video)
    {
        $this->authorizeView($request);
        $path = VideoStorage::pathForUrl($video->video_url);
        if (! $path || $video->video_is_mock || ! empty($video->video_clips['video_pruned_at']) || ! VideoStorage::exists($path)) {
            return back()->with('error', 'Video này không còn file để tải về (chưa ghép xong hoặc đã tự xóa).');
        }
        $name = (Str::slug(Str::limit($video->title, 60, '')) ?: 'video').'-'.$video->id.'.mp4';
        AuditLogger::log('video.downloaded', $video, ['file' => $name]);

        return VideoStorage::isCloud()
            ? redirect()->away(VideoStorage::disk()->temporaryUrl($path, now()->addMinutes(10), ['ResponseContentDisposition' => 'attachment; filename="'.$name.'"']))
            : VideoStorage::disk()->download($path, $name);
    }

    private function authorizeView(Request $request): void
    {
        $u = $request->user();
        abort_unless($u->hasPermission('studio.produce') || $u->hasPermission('approvals.decide') || $u->hasPermission('audit.view'), 403);
    }
}
