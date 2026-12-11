<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\MediaAsset;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\ApprovalService;
use App\Services\AuditLogger;
use App\Services\MediaService;
use App\Services\Studio\PostService;
use App\Services\Studio\ScriptNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Bài đăng fanpage dạng chữ / 1 ảnh / album: AI gợi ý caption → người sửa → duyệt → đăng (hoặc hẹn giờ).
 */
class SocialPostController extends Controller
{
    private const TZ = 'Asia/Ho_Chi_Minh';

    public function __construct(private PostService $posts, private ApprovalService $approvals, private MediaService $media) {}

    public function index(Request $request)
    {
        $this->authorizeView($request);
        $status = $request->query('status');
        $query = SocialPost::with('campaign:id,name', 'socialAccount:id,name,mode', 'creator:id,name')->latest('id');
        if ($status && array_key_exists($status, SocialPost::STATUSES)) {
            $query->where('status', $status);
        }

        return view('posts.index', [
            'posts' => $query->paginate(15)->withQueryString(),
            'status' => $status,
            'counts' => SocialPost::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ] + $this->formOptions($request));
    }

    public function create()
    {
        return redirect()->to(route('posts.index').'#new-post');
    }

    public function store(Request $request)
    {
        $this->authorizeProduce($request);
        $data = $this->validated($request, true);
        $data['scheduled_at'] = self::localTime($data['scheduled_at'] ?? null);
        if ($data['scheduled_at'] && $data['scheduled_at']->isPast()) {
            return back()->withInput()->withErrors(['scheduled_at' => 'Giờ đăng phải ở tương lai.']);
        }
        $data['media_ids'] = array_merge($data['media_ids'] ?? [], $this->uploadPhotos($request, $data['campaign_id'] ?? null));

        $post = $this->posts->create($request->user(), $data);
        $message = 'Đã tạo bài đăng nháp.';
        if ($request->boolean('ask_ai')) {
            $this->posts->requestCaptions($post, $request->user());
            $message = 'Đã tạo bài và giao AI viết 3 phiên bản caption.';
        }

        return redirect()->route('posts.show', $post)->with('success', $message);
    }

    public function show(Request $request, SocialPost $post)
    {
        $this->authorizeView($request);
        $post->load('campaign:id,name', 'socialAccount', 'creator:id,name', 'runs');

        return view('posts.show', [
            'post' => $post,
            'photos' => $post->photos(),
            'approval' => $post->latestApproval()?->load('events.actor:id,name', 'decider:id,name'),
        ] + $this->formOptions($request));
    }

    public function update(Request $request, SocialPost $post)
    {
        $this->authorizeProduce($request);
        $data = $this->validated($request, false);
        $newIds = $this->uploadPhotos($request, $data['campaign_id'] ?? $post->campaign_id);
        if ($newIds || array_key_exists('media_ids', $data)) {
            $data['media_ids'] = array_merge($data['media_ids'] ?? $post->media_ids ?? [], $newIds);
        }
        $wasPending = $post->status === 'pending_approval';
        $post = $this->posts->update($post, $request->user(), $data);

        $message = $wasPending && $post->status === 'draft'
            ? 'Đã lưu. Nội dung thay đổi nên bài được rút về nháp — hãy gửi duyệt lại.'
            : 'Đã lưu bài đăng.';

        return redirect()->route('posts.show', $post)->with('success', $message);
    }

    public function destroy(Request $request, SocialPost $post)
    {
        $this->authorizeProduce($request);
        abort_unless(in_array($post->status, ['draft', 'changes_requested', 'rejected'], true), 409, 'Chỉ xóa được bài nháp, cần chỉnh sửa hoặc bị từ chối.');
        abort_if($post->ai_status === 'running', 409, 'AI đang viết caption cho bài này.');
        AuditLogger::log('post.deleted', $post, ['title' => $post->title]);
        $post->approvals()->each(fn ($a) => $a->update(['status' => 'rejected']));
        $post->delete();

        return redirect()->route('posts.index')->with('success', 'Đã xóa bài đăng (ảnh vẫn còn trong thư viện).');
    }

    public function captions(Request $request, SocialPost $post)
    {
        $this->authorizeProduce($request);
        $this->posts->requestCaptions($post, $request->user());

        return redirect()->route('posts.show', $post)->with('success', 'AI đang viết 3 phiên bản caption…');
    }

    public function useVariant(Request $request, SocialPost $post)
    {
        $this->authorizeProduce($request);
        $data = $request->validate(['index' => 'required|integer|min:0|max:9']);
        $this->posts->useVariant($post, $request->user(), (int) $data['index']);

        return redirect()->route('posts.show', $post)->with('success', 'Đã dùng phiên bản '.($data['index'] + 1).'. Bạn có thể sửa thêm trước khi gửi duyệt.');
    }

    public function submit(Request $request, SocialPost $post)
    {
        $this->authorizeProduce($request);
        $this->posts->submit($post, $request->user());

        return redirect()->route('posts.show', $post)->with('success', 'Đã gửi người phê duyệt.');
    }

    public function decide(Request $request, SocialPost $post)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(ApprovalService::ACTIONS)],
            'comment' => 'nullable|string|max:5000',
        ]);
        $approval = $post->latestApproval();
        abort_unless($approval, 404);
        $user = $request->user();
        if ($data['action'] === 'comment') {
            abort_unless($user->hasPermission('approvals.decide') || (int) $approval->requested_by === $user->id, 403);
        }
        $this->approvals->decide($approval, $user, $data['action'], $data['comment'] ?? null);
        $post->refresh();

        $messages = [
            'approve' => $post->status === 'scheduled'
                ? 'Đã duyệt. Bài sẽ tự đăng lúc '.$post->scheduled_at->setTimezone(self::TZ)->format('H:i d/m/Y').'.'
                : 'Đã duyệt. Đang đăng bài lên fanpage.',
            'reject' => 'Đã từ chối bài đăng.',
            'request_changes' => 'Đã yêu cầu chỉnh sửa.',
            'comment' => 'Đã gửi nhận xét.',
        ];

        return redirect()->route('posts.show', $post)->with('success', $messages[$data['action']]);
    }

    public function schedule(Request $request, SocialPost $post)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('studio.produce') || $user->hasPermission('approvals.decide'), 403);
        $data = $request->validate([
            'action' => 'required|in:set,clear,now',
            'scheduled_at' => 'required_if:action,set|nullable|date_format:Y-m-d\\TH:i',
        ], [], ['scheduled_at' => 'giờ đăng']);

        $this->posts->schedule($post, $user, $data['action'] === 'set' ? self::localTime($data['scheduled_at']) : null, $data['action'] === 'now');
        $message = match ($data['action']) {
            'now' => 'Đang đăng bài lên fanpage…',
            'clear' => 'Đã bỏ hẹn giờ: bài sẽ đăng ngay khi được duyệt.',
            default => 'Đã hẹn giờ đăng lúc '.self::localTime($data['scheduled_at'])->setTimezone(self::TZ)->format('H:i d/m/Y').'.',
        };

        return redirect()->route('posts.show', $post)->with('success', $message);
    }

    public function retryPublish(Request $request, SocialPost $post)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('approvals.decide') || $user->hasPermission('studio.produce'), 403);
        $this->posts->retryPublish($post, $user);

        return redirect()->route('posts.show', $post)->with('success', 'Đang thử đăng lại lên fanpage.');
    }

    // ───────────── tiện ích ─────────────

    private function validated(Request $request, bool $creating): array
    {
        $org = $request->user()->organization_id;
        $data = $request->validate([
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:200'],
            'type' => [$creating ? 'required' : 'sometimes', Rule::in(array_keys(SocialPost::TYPES))],
            'brief' => 'nullable|string|max:3000',
            'message' => 'nullable|string|max:5000',
            'hashtags' => 'nullable|string|max:1000',
            'media_ids' => 'nullable|array|max:'.SocialPost::MAX_PHOTOS,
            'media_ids.*' => ['integer', Rule::exists('media_assets', 'id')->where('organization_id', $org)->where('kind', 'image')],
            'photos' => 'nullable|array|max:'.SocialPost::MAX_PHOTOS,
            'photos.*' => MediaService::rules('image'),
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('organization_id', $org)],
            'social_account_id' => ['nullable', 'integer', Rule::exists('social_accounts', 'id')->where('organization_id', $org)->where('enabled', true)],
            'scheduled_at' => 'nullable|date_format:Y-m-d\\TH:i',
        ], [
            'photos.*.extensions' => 'Ảnh phải là JPG, PNG, WEBP hoặc GIF.',
            'photos.*.max' => 'Ảnh vượt dung lượng tối đa '.round(config('media.max_kb.image') / 1024).' MB.',
            'photos.*.uploaded' => 'Tải ảnh thất bại (có thể vượt giới hạn upload của máy chủ).',
            'media_ids.max' => 'Mỗi bài tối đa '.SocialPost::MAX_PHOTOS.' ảnh.',
        ], [
            'title' => 'tên bài', 'type' => 'loại bài', 'brief' => 'ý tưởng', 'message' => 'nội dung', 'social_account_id' => 'fanpage', 'scheduled_at' => 'giờ đăng',
        ]);
        if (array_key_exists('hashtags', $data) || $creating) {
            $data['hashtags'] = ScriptNormalizer::hashtags($data['hashtags'] ?? '');
        }
        if (! $creating && ! $request->has('media_ids') && $request->boolean('photos_submitted')) {
            $data['media_ids'] = []; // bỏ chọn hết ảnh
        }
        unset($data['photos']);
        if (! $creating) {
            unset($data['scheduled_at']); // đổi giờ đăng đi qua posts.schedule
        }

        return $data;
    }

    /** Ảnh tải lên trực tiếp trong form bài đăng → lưu vào thư viện, trả về id. */
    private function uploadPhotos(Request $request, ?int $campaignId): array
    {
        $files = $request->file('photos', []);
        if ($files) {
            $this->authorizeMedia($request);
        }

        return array_map(fn ($file) => $this->media->store($file, $request->user(), ['campaign_id' => $campaignId], 'image')->id, $files);
    }

    private function formOptions(Request $request): array
    {
        $canProduce = $request->user()->hasPermission('studio.produce');

        return [
            'campaigns' => Campaign::whereNotIn('status', ['archived', 'completed'])->orderBy('name')->get(['id', 'name']),
            'fanpages' => SocialAccount::where('enabled', true)->orderBy('name')->get(),
            'images' => $canProduce ? MediaAsset::where('kind', 'image')->latest('id')->limit(60)->get() : collect(),
        ];
    }

    private static function localTime(?string $value): ?CarbonImmutable
    {
        return $value ? CarbonImmutable::createFromFormat('Y-m-d\\TH:i', $value, self::TZ)->utc() : null;
    }

    private function authorizeView(Request $request): void
    {
        $u = $request->user();
        abort_unless($u->hasPermission('studio.produce') || $u->hasPermission('approvals.decide') || $u->hasPermission('audit.view'), 403);
    }

    private function authorizeProduce(Request $request): void
    {
        abort_unless($request->user()->hasPermission('studio.produce'), 403);
    }

    private function authorizeMedia(Request $request): void
    {
        abort_unless($request->user()->hasPermission('media.manage'), 403, 'Bạn không có quyền tải file lên thư viện.');
    }
}
