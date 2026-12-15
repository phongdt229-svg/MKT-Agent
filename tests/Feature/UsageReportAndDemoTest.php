<?php

namespace Tests\Feature;

use App\Models\AiPlan;
use App\Models\AiRun;
use App\Models\User;
use App\Models\VideoProject;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class UsageReportAndDemoTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    public function test_report_sums_tokens_and_cost_and_respects_permissions(): void
    {
        $this->setUpOrganization();
        $agent = \App\Models\Agent::withoutGlobalScopes()->first();
        foreach ([[1000, 500, 'gemini-4-neon', 0], [2000, 1000, 'gemini-4-carbon', 1], [400, 100, 'gemini-4-neon', 40]] as [$in, $out, $model, $daysAgo]) {
            $run = AiRun::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'type' => 'plan_generation', 'agent_id' => $agent->id, 'model' => $model,
                'status' => 'succeeded', 'input_tokens' => $in, 'output_tokens' => $out,
                'estimated_cost' => \App\Services\Ai\ProviderManager::estimateCost($model, $in, $out),
                'requested_by' => $this->users['marketer']->id,
            ]);
            $run->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }

        // 4-neon: 1000*3 + 500*15 = 10500/1e6 = 0.0105; 4-carbon: 2000*4 + 1000*20 = 28000/1e6 = 0.028 → 0.0385 (run 40 ngày trước bị loại)
        $res = $this->actingAs($this->users['manager'])->get('/reports/usage?preset=30d')->assertOk();
        $res->assertSee('$0,0385')->assertSee('gemini-4-carbon')->assertSee('4,5K'); // token: 1500 + 3000
        $res->assertSee('href="'.url('/campaigns').'"', false)->assertDontSee('/api/v1/campaigns'); // menu không trỏ nhầm sang API
        $this->actingAs($this->users['manager'])->get('/reports/usage?from=2000-01-01&to=2000-01-31')->assertOk();

        $csv = $this->actingAs($this->users['auditor'])->get('/reports/usage/export?preset=90d')->assertOk();
        $this->assertStringContainsString('gemini-4-carbon', $csv->streamedContent());
        $this->assertSame(4, substr_count(trim($csv->streamedContent()), "\n") + 1); // tiêu đề + 3 dòng

        $this->actingAs($this->users['marketer'])->get('/reports/usage')->assertForbidden();
    }

    public function test_report_shows_response_time_and_success_rate(): void
    {
        $this->setUpOrganization();
        $writer = \App\Models\Agent::withoutGlobalScopes()->where('code', 'content_writer')->first();
        $start = now()->subHour();
        // 20 lần chạy model nhanh 1..20 giây (1 lần lỗi) + 1 lần đang chờ (không tính thời gian)
        foreach (range(1, 20) as $i) {
            AiRun::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'type' => 'task_execution', 'agent_id' => $writer->id,
                'provider_id' => $this->mockProvider->id, 'model' => 'fast-model', 'status' => $i === 20 ? 'failed' : 'succeeded',
                'started_at' => $start, 'finished_at' => $start->copy()->addSeconds($i), 'requested_by' => $this->users['manager']->id,
            ]);
        }
        AiRun::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'type' => 'task_execution', 'agent_id' => $writer->id,
            'provider_id' => $this->mockProvider->id, 'model' => 'fast-model', 'status' => 'pending', 'requested_by' => $this->users['manager']->id]);
        AiRun::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'type' => 'plan_generation',
            'provider_id' => $this->mockProvider->id, 'model' => 'slow-model', 'status' => 'succeeded',
            'started_at' => $start, 'finished_at' => $start->copy()->addSeconds(125), 'requested_by' => $this->users['manager']->id]);

        $report = \App\Support\UsageReport::range(now()->subDay()->toImmutable(), now()->toImmutable());
        $byProvider = $report['performance']['by_provider']->keyBy('name');
        $fast = $byProvider[$this->mockProvider->name.' · fast-model'];
        $this->assertSame(21, $fast['runs']);
        $this->assertSame(95.0, $fast['success_rate']); // 19/20 lần đã xong, lần đang chờ không tính
        $this->assertSame(10.5, $fast['avg_seconds']);
        $this->assertSame(19.0, $fast['p95_seconds']);
        $this->assertSame(20.0, $fast['max_seconds']);
        $this->assertSame($this->mockProvider->name.' · slow-model', $report['performance']['by_provider']->first()['name']); // chậm nhất lên đầu
        $this->assertSame(1, $report['performance']['by_agent']->firstWhere('name', 'AI Manager / khác')['runs']);

        $this->actingAs($this->users['manager'])->get('/reports/usage?preset=7d')->assertOk()
            ->assertSee('Hiệu năng AI')->assertSee('10,5 giây')->assertSee('2 phút 5 giây')->assertSee('95%');
    }

    public function test_report_includes_video_costs_by_day_month_year(): void
    {
        $this->setUpOrganization();
        $video = \App\Models\VideoProject::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Phim Tết', 'brief' => 'b', 'status' => 'pending_approval',
        ]);
        foreach ([[0, 10, 0.7], [0, 8, 0.56], [40, 15, 1.05], [400, 10, 0.7]] as [$daysAgo, $sec, $cost]) {
            \App\Models\VideoUsage::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'video_project_id' => $video->id, 'provider' => 'gemini',
                'model' => 'gemini-omni-1.2-flash', 'resolution' => '720p', 'scene' => 1, 'seconds' => $sec,
                'cost_usd' => $cost, 'created_at' => now()->subDays($daysAgo),
            ]);
        }
        $this->actingAs($this->users['manager']);

        // 30 ngày: 2 cảnh hôm nay = $1,26 · 18 giây
        $report = \App\Support\UsageReport::range(\Carbon\CarbonImmutable::today()->subDays(29), \Carbon\CarbonImmutable::today());
        $this->assertSame(1.26, $report['video']['cost']);
        $this->assertSame(18, $report['video']['seconds']);
        $this->assertSame(1.26, end($report['series'])['video_cost']);
        $this->get('/reports/usage?preset=30d')->assertOk()->assertSee('Phim Tết')->assertSee('$1,26')->assertSee('18 giây');

        // Theo tháng (12 tháng) và theo năm (khoảng 2 năm)
        $this->get('/reports/usage?preset=12m')->assertOk()->assertSee('Bảng chi phí theo tháng')->assertSee('Tháng '.now()->format('m/Y'));
        $from = now()->subYears(2)->startOfYear()->toDateString();
        $res = $this->get("/reports/usage?from={$from}&to=".now()->toDateString().'&group=year')->assertOk();
        $res->assertSee('Bảng chi phí theo năm')->assertSee('Năm '.now()->format('Y'))->assertSee('$3,01'); // tổng cả 4 cảnh

        // Ngày trên khoảng dài → tự gộp theo tháng
        $this->get('/reports/usage?preset=12m&group=day')->assertOk()->assertSee('gộp theo tháng');

        $csv = $this->get('/reports/usage/export?preset=30d')->streamedContent();
        $this->assertSame(2, substr_count($csv, 'Làm phim AI (cảnh'));
    }

    public function test_demo_seeder_builds_every_feature_and_is_rerunnable(): void
    {
        config(['studio.video.mock_render_seconds' => 0]);
        $this->seed(DemoDataSeeder::class);
        $counts = fn () => [AiRun::withoutGlobalScopes()->count(), VideoProject::withoutGlobalScopes()->count(), AiPlan::withoutGlobalScopes()->count()];
        $first = $counts();
        $this->seed(DemoDataSeeder::class);
        $this->assertSame($first, $counts());

        $statuses = AiPlan::withoutGlobalScopes()->pluck('status')->unique()->sort()->values()->all();
        foreach (['approved', 'failed', 'pending_approval', 'rejected'] as $s) {
            $this->assertContains($s, $statuses);
        }
        $this->assertGreaterThan(30, $first[0]);
        $this->assertGreaterThan(0, (float) AiRun::withoutGlobalScopes()->sum('estimated_cost'));
        $this->assertFalse(User::where('email', 'nghiviec@example.com')->first()->is_active);

        $manager = User::where('email', 'manager@example.com')->first();
        foreach (['/', '/reports/usage', '/reports/usage?preset=90d', '/studio', '/approvals?status=all', '/ai', '/ai/runs', '/tasks', '/tasks/board', '/agents', '/providers', '/fanpages', '/campaigns', '/admin/audit', '/office/state'] as $url) {
            $this->actingAs($manager)->get($url)->assertOk();
        }
        foreach (AiPlan::withoutGlobalScopes()->get() as $plan) {
            $this->actingAs($manager)->get("/ai/plans/{$plan->id}")->assertOk();
        }
        foreach (VideoProject::withoutGlobalScopes()->get() as $video) {
            $this->actingAs($manager)->get("/studio/{$video->id}")->assertOk();
        }
    }
}
