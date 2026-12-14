<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AiRun;
use App\Models\Campaign;
use App\Models\SocialAccount;
use App\Models\VideoProject;
use App\Models\VideoTemplate;
use App\Services\AuditLogger;
use App\Services\Studio\StudioService;
use App\Support\AiBudget;
use App\Support\CostEstimator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tạo nhiều video một lần (mỗi dòng 1 video) và quản lý mẫu video.
 * Bước 1 xem trước số video + chi phí ước tính, bước 2 mới giao cho Biên kịch AI.
 * Mỗi video vẫn phải được người có quyền duyệt trước khi đăng.
 */
class VideoBulkController extends Controller
{
    public const MAX_ITEMS = 20;
    private const TZ = 'Asia/Ho_Chi_Minh';

    public function __construct(private StudioService $studio) {}

    public function create(Request $request)
    {
        $this->authorizeProduce($request);

        return view('studio.bulk', $this->formData($request) + ['preview' => null]);
    }

    /** Xem trước (không có confirm) hoặc tạo thật (confirm=1). */
    public function store(Request $request)
    {
        $this->authorizeProduce($request);
        $data = $this->validated($request);
        $items = self::parseItems($data['items']);
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Hãy nhập ít nhất 1 dòng "Tên video | nội dung riêng".']);
        }
        if (count($items) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['items' => 'Mỗi lần tạo tối đa '.self::MAX_ITEMS.' video ('.count($items).' dòng).']);
        }
        $remaining = $this->remainingRuns($request);
        if (count($items) > $remaining) {
            throw ValidationException::withMessages(['items' => 'Hôm nay bạn chỉ còn '.$remaining.' lượt AI (giới hạn '.config('ai.max_runs_per_user_per_day').' lượt/ngày), không đủ cho '.count($items).' video.']);
        }
        $schedule = $this->schedule($data, count($items));

        if (! $request->boolean('confirm')) {
            return view('studio.bulk', $this->formData($request) + [
                'preview' => [
                    'items' => $items,
                    'schedule' => $schedule,
                    'estimate' => $this->estimate($request, count($items), (int) $data['duration_seconds'], (bool) ($data['auto_render'] ?? false)),
                    'budget' => AiBudget::status($request->user()->organization_id),
                    'remaining_runs' => $remaining,
                ],
            ]);
        }

        $created = [];
        foreach ($items as $i => $item) {
            $created[] = $this->studio->create($request->user(), [
                'title' => $item['title'],
                'brief' => trim(($data['brief'] ?? '')."\n".$item['brief']) ?: $item['title'],
                'tone' => $data['tone'] ?? null,
                'duration_seconds' => (int) $data['duration_seconds'],
                'campaign_id' => $data['campaign_id'] ?? null,
                'social_account_id' => $data['social_account_id'] ?? null,
                'auto_render' => (bool) ($data['auto_render'] ?? false),
                'scheduled_at' => $schedule[$i] ?? null,
            ]);
        }
        if (! empty($data['template_id'])) {
            VideoTemplate::whereKey($data['template_id'])->increment('used_count');
        }
        AuditLogger::log('video.bulk_created', $created[0], ['count' => count($created), 'ids' => array_map(fn ($p) => $p->id, $created)]);

        return redirect()->route('studio.index')->with('success', 'Đã giao '.count($created).' video cho Biên kịch AI. Mỗi video vẫn cần được duyệt trước khi đăng.');
    }

    // ───────────────────────── Mẫu video ─────────────────────────

    public function storeTemplate(Request $request)
    {
        $this->authorizeProduce($request);
        $org = $request->user()->organization_id;
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'title' => 'nullable|string|max:200',
            'brief' => 'required|string|max:5000',
            'tone' => 'nullable|string|max:100',
            'duration_seconds' => ['required', 'integer', Rule::in(config('studio.durations'))],
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('organization_id', $org)],
            'social_account_id' => ['nullable', 'integer', Rule::exists('social_accounts', 'id')->where('organization_id', $org)],
        ], [], ['name' => 'tên mẫu', 'brief' => 'nội dung yêu cầu', 'duration_seconds' => 'thời lượng']);
        $template = VideoTemplate::create($data + ['created_by' => $request->user()->id]);
        AuditLogger::log('video_template.created', $template, ['name' => $template->name]);

        return back()->with('success', "Đã lưu mẫu “{$template->name}”. Chọn mẫu ở ô “Bắt đầu từ mẫu” khi tạo video.");
    }

    /** Lưu yêu cầu của 1 video có sẵn thành mẫu. */
    public function templateFromVideo(Request $request, VideoProject $video)
    {
        $this->authorizeProduce($request);
        $data = $request->validate(['name' => 'required|string|max:150'], [], ['name' => 'tên mẫu']);
        $template = VideoTemplate::create([
            'name' => $data['name'], 'title' => $video->title, 'brief' => $video->brief, 'tone' => $video->tone,
            'duration_seconds' => in_array($video->duration_seconds, config('studio.durations'), true) ? $video->duration_seconds : config('studio.default_duration'),
            'social_account_id' => $video->social_account_id, 'campaign_id' => $video->campaign_id,
            'created_by' => $request->user()->id,
        ]);
        AuditLogger::log('video_template.created', $template, ['name' => $template->name, 'from_video' => $video->id]);

        return back()->with('success', "Đã lưu mẫu “{$template->name}”.");
    }

    public function destroyTemplate(Request $request, VideoTemplate $template)
    {
        $this->authorizeProduce($request);
        AuditLogger::log('video_template.deleted', $template, ['name' => $template->name]);
        $template->delete();

        return back()->with('success', 'Đã xóa mẫu.');
    }

    // ───────────────────────── Hỗ trợ ─────────────────────────

    /**
     * Mỗi dòng 1 video: "Tên video | nội dung riêng" (phần sau dấu | có thể bỏ trống).
     *
     * @return list<array{title: string, brief: string}>
     */
    public static function parseItems(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$title, $brief] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            if ($title === '') {
                continue;
            }
            $out[] = ['title' => mb_substr($title, 0, 200), 'brief' => mb_substr($brief, 0, 2000)];
        }

        return $out;
    }

    private function validated(Request $request): array
    {
        $org = $request->user()->organization_id;

        return $request->validate([
            'items' => 'required|string|max:30000',
            'brief' => 'nullable|string|max:5000',
            'tone' => 'nullable|string|max:100',
            'duration_seconds' => ['required', 'integer', Rule::in(config('studio.durations'))],
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('organization_id', $org)],
            'social_account_id' => ['nullable', 'integer', Rule::exists('social_accounts', 'id')->where('organization_id', $org)->where('enabled', true)],
            'template_id' => ['nullable', 'integer', Rule::exists('video_templates', 'id')->where('organization_id', $org)],
            'auto_render' => 'nullable|boolean',
            'start_at' => 'nullable|date_format:Y-m-d\\TH:i',
            'every_hours' => 'nullable|integer|min:1|max:720',
        ], [], [
            'items' => 'danh sách video', 'brief' => 'nội dung chung', 'duration_seconds' => 'thời lượng',
            'social_account_id' => 'fanpage', 'start_at' => 'giờ đăng video đầu', 'every_hours' => 'khoảng cách',
        ]);
    }

    /** Giờ đăng từng video: video đầu lúc start_at, các video sau cách nhau every_hours giờ (UTC). */
    private function schedule(array $data, int $count): array
    {
        if (empty($data['start_at'])) {
            return [];
        }
        $start = CarbonImmutable::createFromFormat('Y-m-d\\TH:i', $data['start_at'], self::TZ)->utc();
        if ($start->isPast()) {
            throw ValidationException::withMessages(['start_at' => 'Giờ đăng phải ở tương lai.']);
        }
        $every = (int) ($data['every_hours'] ?? 24);

        return array_map(fn ($i) => $start->addHours($i * $every), range(0, $count - 1));
    }

    private function estimate(Request $request, int $videos, int $seconds, bool $autoRender): array
    {
        $script = \App\Models\Agent::where('code', config('studio.script_agent_code'))->with('provider')->first()?->effectiveModel();
        $model = $script ?? 'gemini-3.5-flash-lite';
        $r = CostEstimator::estimate([
            'videos' => $videos, 'seconds' => $seconds,
            'resolution' => config('studio.video.gemini.resolution'),
            'model' => $model, 'script_runs' => 1, 'render_runs' => 1,
        ], CostEstimator::calibration($request->user()->organization_id, $model));
        $renderPaid = config('studio.video.driver') === 'gemini';

        return $r + [
            'auto_render' => $autoRender,
            'render_paid' => $renderPaid,
            // Tiền tiêu ngay khi bấm tạo: kịch bản, cộng tiền làm phim nếu tự làm phim bằng Gemini
            'now_total' => round($r['script_total'] + ($autoRender && $renderPaid ? $r['video_total'] : 0), 6),
        ];
    }

    private function remainingRuns(Request $request): int
    {
        $today = AiRun::withoutGlobalScopes()->where('requested_by', $request->user()->id)
            ->where('created_at', '>=', now()->startOfDay())->count();

        return max(0, (int) config('ai.max_runs_per_user_per_day') - $today);
    }

    private function formData(Request $request): array
    {
        return [
            'templates' => VideoTemplate::orderBy('name')->get(),
            'campaigns' => Campaign::whereNotIn('status', ['archived', 'completed'])->orderBy('name')->get(['id', 'name']),
            'fanpages' => SocialAccount::where('enabled', true)->orderBy('name')->get(),
            'maxItems' => self::MAX_ITEMS,
        ];
    }

    private function authorizeProduce(Request $request): void
    {
        abort_unless($request->user()->hasPermission('studio.produce'), 403);
    }
}
