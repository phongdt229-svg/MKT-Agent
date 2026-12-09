<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\AiPlan;
use App\Models\AiProvider;
use App\Models\AiRun;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\Task;
use App\Models\User;
use App\Models\VideoProject;
use App\Models\VideoUsage;
use App\Services\Ai\PlanNormalizer;
use App\Services\Ai\ProviderManager;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

/**
 * Dữ liệu mẫu bao phủ mọi chức năng (gọi từ DemoDataSeeder, chạy lại an toàn):
 * người dùng bị khóa, Provider/Agent ở nhiều trạng thái, phiên bản Agent, kế hoạch AI
 * ở mọi trạng thái, lịch sử AI Run có token & chi phí (cho báo cáo), bình luận/lịch sử
 * nhiệm vụ, nhiệm vụ con và Audit Log.
 */
class FeatureDemoSeeder extends Seeder
{
    private Organization $org;

    /** @var array<string, User> */
    private array $u = [];

    /** @var \Illuminate\Support\Collection<string, Agent> */
    private $agents;

    public function run(): void
    {
        mt_srand(20261208); // số liệu ổn định giữa các lần chạy
        $this->org = Organization::where('name', 'Công ty Demo')->firstOrFail();
        foreach (['admin', 'manager', 'team_leader', 'marketer', 'reviewer', 'auditor'] as $role) {
            $this->u[$role] = User::where('email', "{$role}@example.com")->firstOrFail();
        }

        $this->users();
        $providers = $this->providers();
        $this->agents($providers);
        $this->agents = Agent::withoutGlobalScopes()->where('organization_id', $this->org->id)->get()->keyBy('code');
        $plans = $this->plans();
        $this->runHistory($providers, $plans);
        $this->videoUsageHistory();
        $this->taskActivity();
        $this->auditLog();
    }

    private function users(): void
    {
        User::updateOrCreate(['email' => 'nghiviec@example.com'], [
            'name' => 'Nhân viên đã nghỉ (bị khóa)', 'password' => 'password', 'role' => 'marketer',
            'organization_id' => $this->org->id, 'is_active' => false,
        ]);
        User::updateOrCreate(['email' => 'content@example.com'], [
            'name' => 'Trần Content', 'password' => 'password', 'role' => 'marketer',
            'organization_id' => $this->org->id, 'is_active' => true,
        ]);
        $this->u['content'] = User::where('email', 'content@example.com')->first();
    }

    /** @return array<string, AiProvider> */
    private function providers(): array
    {
        $q = fn () => AiProvider::withoutGlobalScopes()->where('organization_id', $this->org->id);
        $mock = $q()->where('type', 'mock')->firstOrFail();
        $mock->forceFill(['last_checked_at' => now()->subHours(3), 'last_check_status' => 'ok', 'last_check_message' => 'Mock provider luôn sẵn sàng (không gọi mạng).'])->save();

        $claude = $q()->where('name', 'Anthropic Claude')->firstOrFail();
        if (! $claude->hasApiKey()) {
            $claude->forceFill(['last_checked_at' => now()->subDay(), 'last_check_status' => 'failed', 'last_check_message' => 'Chưa cấu hình API key.'])->save();
        }

        $ollama = AiProvider::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $this->org->id, 'name' => 'Ollama (máy local)'],
            ['type' => 'openai_compatible', 'base_url' => 'http://127.0.0.1:11434/v1', 'default_model' => 'llama3.1',
                'models' => ['qwen2.5'], 'enabled' => false, 'created_by' => $this->u['admin']->id],
        );

        // Google Gemini: dùng GEMINI_API_KEY trong .env; chỉ bật khi đã có key
        $gemini = AiProvider::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $this->org->id, 'name' => 'Google Gemini'],
            ['type' => 'gemini', 'default_model' => 'gemini-4-hydrogen',
                'models' => ['gemini-4-neon', 'gemini-4-carbon', 'gemini-3.8-flash', 'gemini-3.5-flash-lite'],
                'enabled' => (bool) config('ai.gemini.api_key'), 'timeout_seconds' => 180, 'created_by' => $this->u['admin']->id],
        );

        return ['mock' => $mock, 'claude' => $claude, 'ollama' => $ollama, 'gemini' => $gemini];
    }

    private function agents(array $p): void
    {
        $email = Agent::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $this->org->id, 'code' => 'email_marketer'],
            ['name' => 'Email Marketing', 'role' => 'Soạn chuỗi email chăm sóc khách hàng', 'description' => 'Agent đang tạm tắt để thử trạng thái "Đã tắt".',
                'capabilities' => ['email', 'automation'], 'provider_id' => $p['mock']->id, 'enabled' => false, 'version' => 1, 'created_by' => $this->u['admin']->id],
        );
        if ($email->wasRecentlyCreated) {
            $email->versions()->create(['version' => 1, 'snapshot' => $email->snapshot(), 'created_by' => $this->u['admin']->id]);
        }

        // Lịch sử phiên bản cấu hình Agent: Content Writer v1 → v2
        $writer = Agent::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('code', 'content_writer')->first();
        if ($writer && $writer->version === 1) {
            $writer->update([
                'system_instructions' => 'Bạn là Content Writer: viết ngắn gọn, giọng gần gũi, luôn có lời kêu gọi hành động. Không bịa số liệu.',
                'version' => 2, 'updated_by' => $this->u['manager']->id,
            ]);
            $writer->versions()->create(['version' => 2, 'snapshot' => $writer->snapshot(), 'created_by' => $this->u['manager']->id]);
        }
    }

    /** Kế hoạch AI ở mọi trạng thái. @return array<string, AiPlan> */
    private function plans(): array
    {
        $camp = fn (string $like) => Campaign::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('name', 'like', $like)->first();
        $tet = $camp('Tết 2027%');
        $app = $camp('Ra mắt ứng dụng%');
        $cafe = $camp('Khai trương%');

        $out = [];
        $out['approved'] = $this->plan('Kế hoạch ra mắt ShopNhanh 8 tuần', $app, 'approved', 12, [
            ['Nghiên cứu hành vi chủ shop online', 'research_analyst', 'high', 'done'],
            ['Thông điệp định vị ShopNhanh', 'marketing_strategist', 'high', 'done'],
            ['Viết 4 bài blog hướng dẫn bán hàng', 'content_writer', 'normal', 'in_progress'],
            ['Kịch bản 3 video giới thiệu tính năng', 'social_media_specialist', 'normal', 'todo'],
            ['Thiết lập đo lường chuyển đổi', 'data_analyst', 'normal', 'review'],
        ], approvedBy: $this->u['manager']);
        $out['rejected'] = $this->plan('Chạy quảng cáo TikTok 500 triệu cho Góc Phố', $cafe, 'rejected', 9, [
            ['Lập 10 nhóm quảng cáo TikTok', 'ads_specialist', 'urgent', null],
        ], rejectReason: 'Ngân sách vượt quá kế hoạch khai trương (40 triệu).');
        $out['revised'] = $this->plan('Chuỗi email chăm sóc khách mua quà Tết', $tet, 'pending_approval', 2, [
            ['Viết 5 email chăm sóc sau mua', 'content_writer', 'normal', null],
            ['Phân nhóm khách theo giá trị đơn', 'data_analyst', 'normal', null],
            ['Kiểm tra chính tả & link', 'marketing_qa', 'low', null],
        ], revised: true);
        $out['failed'] = $this->plan('Phân tích đối thủ ngành cà phê Quận 3', $cafe, 'failed', 1, []);

        return $out;
    }

    private function plan(string $title, ?Campaign $campaign, string $status, int $daysAgo, array $tasks, ?User $approvedBy = null, ?string $rejectReason = null, bool $revised = false): AiPlan
    {
        $existing = AiPlan::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('title', $title)->first();
        if ($existing) {
            return $existing;
        }
        $at = now()->subDays($daysAgo)->setTime(9, 30);
        $requester = $this->u['marketer'];
        $plan = AiPlan::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'campaign_id' => $campaign?->id, 'title' => $title,
            'input' => ['objective' => $title, 'channels' => ['facebook', 'website', 'email']],
            'status' => $status, 'requested_by' => $requester->id,
        ]);
        $this->stamp($plan, $at);

        if ($status === 'failed') {
            $this->planRun($plan, 'plan_generation', 'failed', $at, 'claude-sonnet-5-5', error: ['RATE_LIMITED', 'Provider đang giới hạn tần suất (429). Vui lòng thử lại sau.']);

            return $plan;
        }

        $content = PlanNormalizer::normalize([
            'summary' => "Đề xuất (dữ liệu mẫu): {$title}.",
            'assumptions' => ['Ngân sách theo chiến dịch đã duyệt.', 'Đội ngũ hiện tại đủ nhân sự triển khai.'],
            'target_audience' => $campaign?->target_audience ?? 'Khách hàng mục tiêu của chiến dịch',
            'key_messages' => ['Tiết kiệm thời gian', 'Dễ dùng, hiệu quả ngay'],
            'channels' => ['facebook', 'website', 'email'],
            'phases' => [['name' => 'Chuẩn bị', 'duration_days' => 7, 'goals' => 'Nghiên cứu & brief'], ['name' => 'Triển khai', 'duration_days' => 21, 'goals' => 'Sản xuất & phân phối nội dung']],
            'tasks' => array_map(fn ($t) => ['title' => $t[0], 'description' => 'Kết quả bàn giao rõ ràng, có số liệu.', 'agent_code' => $t[1], 'priority' => $t[2], 'due_in_days' => 7, 'estimated_minutes' => 240], $tasks),
            'budget' => ['amount' => $campaign?->budget ? (float) $campaign->budget : null, 'currency' => 'VND', 'notes' => 'Theo ngân sách chiến dịch.'],
            'kpis' => [['name' => 'Khách hàng tiềm năng', 'target' => '500', 'measurement' => 'Form đăng ký']],
            'risks' => ['Chậm duyệt nội dung'],
            'questions' => ['Có cần bản tiếng Anh không?'],
        ], $this->agents->keys()->all());

        $run1 = $this->planRun($plan, 'plan_generation', 'succeeded', $at->copy()->addMinutes(1), 'claude-sonnet-5-5', $content);
        $plan->versions()->create(['version' => 1, 'content' => $content, 'source' => 'ai', 'ai_run_id' => $run1->id])
            ->forceFill(['created_at' => $at->copy()->addMinutes(2)])->save();
        $version = 1;

        $approval = Approval::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'subject_type' => 'ai_plan', 'subject_id' => $plan->id,
            'subject_version' => 1, 'status' => 'pending', 'requested_by' => $requester->id,
        ]);
        $event = fn (?User $actor, string $action, int $v, ?string $comment, CarbonInterface $when) => $approval->events()
            ->create(['actor_id' => $actor?->id, 'action' => $action, 'subject_version' => $v, 'comment' => $comment])
            ->forceFill(['created_at' => $when])->save();
        $event($requester, 'submitted', 1, null, $at->copy()->addMinutes(2));

        if ($revised) {
            $event($this->u['reviewer'], 'changes_requested', 1, 'Thêm bước phân nhóm khách trước khi viết email.', $at->copy()->addHours(2));
            $run2 = $this->planRun($plan, 'plan_revision', 'succeeded', $at->copy()->addHours(2)->addMinutes(1), 'claude-sonnet-5-5', $content);
            $plan->versions()->create(['version' => 2, 'content' => $content, 'source' => 'ai', 'ai_run_id' => $run2->id, 'note' => 'AI chỉnh theo nhận xét'])
                ->forceFill(['created_at' => $at->copy()->addHours(2)->addMinutes(2)])->save();
            $event(null, 'resubmitted', 2, null, $at->copy()->addHours(2)->addMinutes(2));
            $edited = $content;
            $edited['summary'] .= ' (Người dùng bổ sung KPI tỷ lệ mở email ≥ 35%.)';
            $edited['kpis'][] = ['name' => 'Tỷ lệ mở email', 'target' => '≥ 35%', 'measurement' => 'Công cụ gửi email'];
            $plan->versions()->create(['version' => 3, 'content' => $edited, 'source' => 'human', 'note' => 'Bổ sung KPI email', 'created_by' => $requester->id])
                ->forceFill(['created_at' => $at->copy()->addHours(3)])->save();
            $event($requester, 'edited', 3, 'Bổ sung KPI email', $at->copy()->addHours(3));
            $version = 3;
        }

        if ($approvedBy) {
            $approval->update(['status' => 'approved', 'decided_by' => $approvedBy->id, 'decided_at' => $at->copy()->addHours(4)]);
            $event($approvedBy, 'approved', $version, 'Đồng ý triển khai.', $at->copy()->addHours(4));
            foreach ($tasks as $t) {
                $agent = $this->agents->get($t[1]);
                Task::withoutGlobalScopes()->create([
                    'organization_id' => $this->org->id, 'campaign_id' => $campaign?->id, 'ai_plan_id' => $plan->id,
                    'title' => $t[0], 'description' => 'Tạo từ kế hoạch AI đã duyệt.', 'assignee_type' => $agent ? 'agent' : null,
                    'assignee_id' => $agent?->id, 'priority' => $t[2], 'status' => $t[3] ?? 'todo',
                    'due_at' => now()->addDays(mt_rand(1, 14))->endOfDay(), 'estimated_minutes' => 240,
                    'source' => 'ai_plan', 'created_by' => $requester->id,
                ]);
            }
            $plan->update(['tasks_created_at' => $at->copy()->addHours(4)]);
        }
        if ($rejectReason) {
            $approval->update(['status' => 'rejected', 'decided_by' => $this->u['manager']->id, 'decided_at' => $at->copy()->addHours(5)]);
            $event($this->u['manager'], 'rejected', 1, $rejectReason, $at->copy()->addHours(5));
        }
        $plan->update(['current_version' => $version]);

        return $plan;
    }

    private function planRun(AiPlan $plan, string $type, string $status, CarbonInterface $at, string $model, ?array $content = null, ?array $error = null): AiRun
    {
        $agent = $this->agents->get('ai_manager');
        [$in, $out] = $status === 'succeeded' ? [mt_rand(3500, 6500), mt_rand(2200, 4200)] : [null, null];

        return $this->makeRun([
            'type' => $type, 'campaign_id' => $plan->campaign_id, 'ai_plan_id' => $plan->id,
            'agent_id' => $agent?->id, 'model' => $model, 'status' => $status,
            'input_summary' => ['objective' => $plan->title, 'demo' => true],
            'output' => $content ? json_encode($content, JSON_UNESCAPED_UNICODE) : null,
            'input_tokens' => $in, 'output_tokens' => $out,
            'error_code' => $error[0] ?? null, 'error_message' => $error[1] ?? null,
            'requested_by' => $plan->requested_by,
        ], $at, mt_rand(18, 75));
    }

    /** ~35 ngày lịch sử AI Run (đa model, đa loại) để báo cáo token & chi phí có số liệu. */
    /** Lịch sử chi phí làm phim mẫu (~14 tháng) để xem báo cáo theo ngày / tháng / năm. */
    private function videoUsageHistory(): void
    {
        if (VideoUsage::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('meta->demo', true)->exists()) {
            return;
        }
        $videos = VideoProject::withoutGlobalScopes()->where('organization_id', $this->org->id)->get();
        if ($videos->isEmpty()) {
            return;
        }
        $rates = config('studio.video.gemini.usd_per_second');
        $rows = [];
        for ($day = 420; $day >= 1; $day--) {
            if (mt_rand(1, 100) > ($day < 60 ? 45 : 22)) { // càng gần đây càng làm nhiều video
                continue;
            }
            $video = $videos[mt_rand(0, $videos->count() - 1)];
            $res = mt_rand(1, 10) <= 7 ? '720p' : (mt_rand(0, 1) ? '360p' : '1080p');
            $at = now()->subDays($day)->setTime(mt_rand(8, 21), mt_rand(0, 59));
            foreach (range(1, [4, 8, 12][mt_rand(0, 2)]) as $scene) {
                $sec = mt_rand(6, 12);
                $rows[] = [
                    'organization_id' => $this->org->id, 'video_project_id' => $video->id, 'campaign_id' => $video->campaign_id,
                    'requested_by' => $video->requested_by, 'provider' => 'gemini', 'model' => 'gemini-omni-1.2-flash',
                    'resolution' => $res, 'scene' => $scene, 'seconds' => $sec, 'cost_usd' => round($sec * $rates[$res], 4),
                    'meta' => json_encode(['demo' => true]), 'created_at' => $at->copy()->addMinutes($scene * 2),
                ];
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            VideoUsage::withoutGlobalScopes()->insert($chunk);
        }
    }

    private function runHistory(array $providers, array $plans): void
    {
        if (AiRun::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('input_summary->history', true)->exists()) {
            return;
        }
        $videos = VideoProject::withoutGlobalScopes()->where('organization_id', $this->org->id)->get();
        $people = [$this->u['marketer'], $this->u['content'], $this->u['team_leader'], $this->u['manager']];
        $models = [ // model => [tỷ trọng, khoảng token vào, khoảng token ra]
            'claude-sonnet-5-5' => [6, [3000, 9000], [1800, 6000]],
            'claude-opus-5-5' => [2, [5000, 14000], [3000, 9000]],
            'claude-haiku-5-5' => [3, [1500, 5000], [600, 2500]],
            'mock' => [2, [800, 1500], [900, 1600]],
        ];
        $pick = function () use ($models) {
            $r = mt_rand(1, array_sum(array_column($models, 0)));
            foreach ($models as $m => [$w]) {
                if (($r -= $w) <= 0) {
                    return $m;
                }
            }

            return 'mock';
        };

        for ($day = 34; $day >= 0; $day--) {
            $count = mt_rand(0, 100) < 15 ? 0 : mt_rand(1, $day < 7 ? 6 : 4); // có ngày không dùng
            for ($k = 0; $k < $count; $k++) {
                $model = $pick();
                $isVideo = $videos->isNotEmpty() && mt_rand(0, 100) < 55;
                $video = $isVideo ? $videos->random() : null;
                $agent = $this->agents->get($isVideo ? 'script_writer' : 'ai_manager');
                $roll = mt_rand(1, 100);
                $status = $roll <= 6 ? 'failed' : ($roll <= 8 ? 'timeout' : ($roll <= 9 ? 'cancelled' : 'succeeded'));
                [, $inR, $outR] = $models[$model];
                $tokens = $status === 'succeeded' ? [mt_rand(...$inR), mt_rand(...$outR)] : [null, null];
                $error = match ($status) {
                    'failed' => mt_rand(0, 1) ? ['RATE_LIMITED', 'Provider đang giới hạn tần suất (429).'] : ['INVALID_OUTPUT', 'AI trả về dữ liệu không đúng định dạng JSON.'],
                    'timeout' => ['CONNECTION_ERROR', 'Không kết nối được tới Provider (hết thời gian chờ).'],
                    'cancelled' => [null, null],
                    default => [null, null],
                };
                $plan = $isVideo ? null : collect($plans)->except('failed')->random();
                $user = $people[array_rand($people)];

                $this->makeRun([
                    'type' => $isVideo ? (mt_rand(0, 4) ? 'video_script' : 'video_script_revision') : (mt_rand(0, 4) ? 'plan_generation' : 'plan_revision'),
                    'campaign_id' => $video?->campaign_id ?? $plan?->campaign_id,
                    'ai_plan_id' => $plan?->id, 'video_project_id' => $video?->id,
                    'agent_id' => $agent?->id, 'model' => $model,
                    'provider_id' => $model === 'mock' ? $providers['mock']->id : $providers['claude']->id,
                    'status' => $status,
                    'input_summary' => ['title' => $video?->title ?? $plan?->title, 'history' => true],
                    'input_tokens' => $tokens[0], 'output_tokens' => $tokens[1],
                    'error_code' => $error[0], 'error_message' => $error[1],
                    'requested_by' => $user->id,
                ], now()->subDays($day)->setTime(mt_rand(8, 18), mt_rand(0, 59)), mt_rand(12, 140));
            }
        }
    }

    private function makeRun(array $data, CarbonInterface $at, int $seconds): AiRun
    {
        $run = AiRun::withoutGlobalScopes()->create($data + [
            'organization_id' => $this->org->id,
            'provider_id' => $this->agents->get('ai_manager')?->provider_id,
            'agent_version' => 1,
        ]);
        $finished = in_array($run->status, ['succeeded', 'failed', 'timeout', 'cancelled'], true);
        $run->timestamps = false;
        $run->forceFill([
            'estimated_cost' => ProviderManager::estimateCost($run->model, $run->input_tokens, $run->output_tokens),
            'started_at' => $at, 'finished_at' => $finished ? $at->copy()->addSeconds($seconds) : null,
            'created_at' => $at, 'updated_at' => $at->copy()->addSeconds($seconds),
        ])->save();

        return $run;
    }

    /** Bình luận, lịch sử thay đổi và nhiệm vụ con. */
    private function taskActivity(): void
    {
        $task = fn (string $title) => Task::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('title', $title)->first();

        $ads = $task('Đề xuất cấu trúc quảng cáo Facebook mùa Tết');
        if ($ads && $ads->comments()->doesntExist()) {
            $this->comment($ads, $this->u['team_leader'], 'Ads Specialist đã có bản nháp 3 nhóm quảng cáo, đang chờ chốt ngân sách.', 30);
            $this->comment($ads, $this->u['manager'], 'Ngân sách sẽ được duyệt trong tuần này, tạm giữ ở trạng thái Bị chặn.', 20);
            $this->history($ads, $this->u['team_leader'], 'status', 'todo', 'in_progress', 40);
            $this->history($ads, $this->u['team_leader'], 'status', 'in_progress', 'blocked', 30);
        }

        $blog = $task('Viết 3 bài blog gợi ý quà Tết cho nhân viên');
        if ($blog && $blog->comments()->doesntExist()) {
            $this->comment($blog, $this->u['marketer'], 'Bài 1 đã xong bản nháp, nhờ chị xem giúp tiêu đề.', 6);
            $this->comment($blog, $this->u['team_leader'], 'Tiêu đề ổn, bổ sung thêm ảnh minh họa nhé.', 4);
            $this->history($blog, $this->u['team_leader'], 'priority', 'low', 'normal', 50);
            $this->history($blog, $this->u['team_leader'], 'status', 'todo', 'in_progress', 48);
            foreach (['Bài 1: 10 món quà Tết ý nghĩa cho nhân viên' => 'done', 'Bài 2: Quà Tết dưới 500 nghìn' => 'in_progress', 'Bài 3: Cách gói quà Tết chuyên nghiệp' => 'todo'] as $t => $st) {
                Task::withoutGlobalScopes()->create([
                    'organization_id' => $this->org->id, 'campaign_id' => $blog->campaign_id, 'parent_id' => $blog->id,
                    'title' => $t, 'assignee_type' => 'agent', 'assignee_id' => $blog->assignee_id, 'priority' => 'normal',
                    'status' => $st, 'due_at' => now()->addDays(mt_rand(1, 6))->endOfDay(), 'source' => 'manual', 'created_by' => $this->u['team_leader']->id,
                ]);
            }
        }

        foreach ([['Gửi thư mời sự kiện tất niên cho đối tác', 'done'], ['In standee khai trương (hủy do đổi thiết kế)', 'cancelled'], ['Ý tưởng mini game Tết', 'backlog']] as [$title, $status]) {
            Task::withoutGlobalScopes()->firstOrCreate(['organization_id' => $this->org->id, 'title' => $title], [
                'assignee_type' => 'user', 'assignee_id' => $this->u['marketer']->id, 'priority' => 'low', 'status' => $status,
                'due_at' => now()->subDays(2)->endOfDay(), 'source' => 'manual', 'created_by' => $this->u['team_leader']->id,
            ]);
        }
    }

    private function comment(Task $task, User $user, string $body, int $hoursAgo): void
    {
        $c = $task->comments()->create(['user_id' => $user->id, 'body' => $body]);
        $c->timestamps = false;
        $c->forceFill(['created_at' => now()->subHours($hoursAgo), 'updated_at' => now()->subHours($hoursAgo)])->save();
    }

    private function history(Task $task, User $user, string $field, string $old, string $new, int $hoursAgo): void
    {
        $task->histories()->create(['user_id' => $user->id, 'field' => $field, 'old_value' => $old, 'new_value' => $new])
            ->forceFill(['created_at' => now()->subHours($hoursAgo)])->save();
    }

    private function auditLog(): void
    {
        if (AuditLog::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('metadata->demo', true)->exists()) {
            return;
        }
        $entries = [
            [72, 'admin', 'provider.updated', 'AiProvider', ['name' => 'Anthropic Claude', 'api_key' => '[REDACTED]']],
            [70, 'admin', 'provider.tested', 'AiProvider', ['ok' => false]],
            [60, 'admin', 'user.created', 'User', ['email' => 'content@example.com', 'role' => 'marketer']],
            [50, 'manager', 'agent.updated', 'Agent', ['code' => 'content_writer', 'version' => 2]],
            [30, 'admin', 'user.deactivated', 'User', ['email' => 'nghiviec@example.com']],
            [26, 'marketer', 'ai_plan.requested', 'AiPlan', []],
            [22, 'manager', 'approval.approved', 'Approval', ['tasks_created' => 5]],
            [12, 'admin', 'fanpage.created', 'SocialAccount', ['mode' => 'mock']],
            [6, 'reviewer', 'approval.changes_requested', 'Approval', []],
            [2, 'manager', 'video.published', 'VideoProject', ['mode' => 'mock']],
        ];
        foreach ($entries as [$hours, $role, $action, $type, $meta]) {
            AuditLog::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'actor_id' => $this->u[$role]->id, 'action' => $action,
                'subject_type' => $type, 'ip' => '127.0.0.1', 'metadata' => $meta + ['demo' => true],
            ])->forceFill(['created_at' => now()->subHours($hours)])->save();
        }
    }

    private function stamp($model, CarbonInterface $at): void
    {
        $model->timestamps = false;
        $model->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        $model->timestamps = true;
    }
}
