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
        foreach ([[1000, 500, 'claude-sonnet-5-5', 0], [2000, 1000, 'claude-opus-5-5', 1], [400, 100, 'claude-sonnet-5-5', 40]] as [$in, $out, $model, $daysAgo]) {
            $run = AiRun::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'type' => 'plan_generation', 'agent_id' => $agent->id, 'model' => $model,
                'status' => 'succeeded', 'input_tokens' => $in, 'output_tokens' => $out,
                'estimated_cost' => \App\Services\Ai\ProviderManager::estimateCost($model, $in, $out),
                'requested_by' => $this->users['marketer']->id,
            ]);
            $run->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }

        // sonnet: 1000*2 + 500*10 = 7000/1e6 = 0.007; opus: 2000*4 + 1000*20 = 28000/1e6 = 0.028 → 0.035 (run 40 ngày trước bị loại)
        $res = $this->actingAs($this->users['manager'])->get('/reports/usage?preset=30d')->assertOk();
        $res->assertSee('$0,0350')->assertSee('claude-opus-5-5')->assertSee('4,5K'); // token: 1500 + 3000
        $res->assertSee('href="'.url('/campaigns').'"', false)->assertDontSee('/api/v1/campaigns'); // menu không trỏ nhầm sang API
        $this->actingAs($this->users['manager'])->get('/reports/usage?from=2000-01-01&to=2000-01-31')->assertOk();

        $csv = $this->actingAs($this->users['auditor'])->get('/reports/usage/export?preset=90d')->assertOk();
        $this->assertStringContainsString('claude-opus-5-5', $csv->streamedContent());
        $this->assertSame(4, substr_count(trim($csv->streamedContent()), "\n") + 1); // tiêu đề + 3 dòng

        $this->actingAs($this->users['marketer'])->get('/reports/usage')->assertForbidden();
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
