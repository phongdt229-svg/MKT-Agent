<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignKpi;
use App\Models\PostMetric;
use App\Models\SocialAccount;
use App\Models\VideoProject;
use App\Services\Ai\PromptBuilder;
use App\Services\Marketing\CampaignPerformance;
use App\Services\Marketing\FacebookMetricsFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class MarketingPerformanceTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private SocialAccount $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
        $this->page = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage giả lập', 'page_id' => 'demo', 'mode' => 'mock', 'enabled' => true,
        ]);
    }

    private function published(array $attrs = []): VideoProject
    {
        return VideoProject::withoutGlobalScopes()->create($attrs + [
            'organization_id' => $this->org->id, 'title' => 'Video Tết', 'brief' => 'B', 'status' => 'published',
            'social_account_id' => $this->page->id, 'post_id' => 'mock_abc123', 'published_at' => now(),
            'requested_by' => $this->users['marketer']->id,
        ]);
    }

    public function test_metrics_sync_grows_over_time_and_shows_on_pages(): void
    {
        $video = $this->published();
        $this->artisan('metrics:sync')->assertSuccessful();
        $video->refresh();
        $this->assertSame(0, $video->metrics['views']); // vừa đăng
        $this->assertSame(1, PostMetric::withoutGlobalScopes()->count());

        // Chưa đủ 50 phút → không gọi lại
        $this->artisan('metrics:sync')->assertSuccessful();
        $this->assertSame(1, PostMetric::withoutGlobalScopes()->count());

        $this->travel(2)->days();
        $this->artisan('metrics:sync')->assertSuccessful();
        $video->refresh();
        $this->assertGreaterThan(500, $video->metrics['views']);
        $this->assertGreaterThan($video->metrics['views'], $video->metrics['reach']);
        $this->assertSame('mock', $video->metrics['source']);
        $this->assertSame(2, PostMetric::withoutGlobalScopes()->count());

        $this->actingAs($this->users['manager'])->get("/studio/{$video->id}")->assertOk()
            ->assertSee('Hiệu quả bài đăng')->assertSee('Số liệu mô phỏng')->assertSee('class="sparkline"', false);
        $this->actingAs($this->users['marketer'])->get('/reports/performance?days=30&sort=rate')->assertOk()->assertSee('Video Tết');
        $this->actingAs($this->users['auditor'])->get('/reports/performance')->assertOk();
        $this->actingAs($this->users['manager'])->get('/')->assertOk()->assertSee('Bài đăng nổi bật 30 ngày');

        // Nút cập nhật: chống bấm liên tục (2 phút)
        $this->travel(5)->minutes();
        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/metrics")->assertRedirect();
        $this->assertSame(3, PostMetric::withoutGlobalScopes()->count());
        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/metrics")->assertRedirect();
        $this->assertSame(3, PostMetric::withoutGlobalScopes()->count());

        // Bài chưa đăng không có số liệu
        $draft = $this->published(['status' => 'draft', 'post_id' => null]);
        $this->actingAs($this->users['manager'])->post("/studio/{$draft->id}/metrics")->assertStatus(409);
    }

    public function test_publishing_records_baseline_metrics(): void
    {
        $video = $this->published(['status' => 'publishing', 'post_id' => null, 'published_at' => null, 'script' => ['title' => 'x'], 'caption' => 'c']);
        app(\App\Services\Studio\StudioService::class)->executePublish($video->id);
        $this->assertSame('published', $video->fresh()->status);
        $this->assertSame(1, PostMetric::withoutGlobalScopes()->where('video_project_id', $video->id)->count());
    }

    public function test_facebook_metrics_are_parsed_and_missing_insights_permission_is_partial(): void
    {
        $live = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'FP thật', 'page_id' => '111', 'mode' => 'live',
            'access_token' => 'EAAB-secret-777', 'enabled' => true,
        ]);
        $video = $this->published(['social_account_id' => $live->id, 'post_id' => '555']);

        Http::fake([
            'graph.facebook.com/*/555/video_insights*' => Http::response(['data' => [
                ['name' => 'total_video_views', 'values' => [['value' => 4200]]],
                ['name' => 'total_video_impressions', 'values' => [['value' => 9000]]],
                ['name' => 'total_video_impressions_unique', 'values' => [['value' => 7000]]],
                ['name' => 'total_video_avg_time_watched', 'values' => [['value' => 23500]]],
                ['name' => 'total_video_stories_by_action_type', 'values' => [['value' => ['share' => 31, 'like' => 300, 'comment' => 40]]]],
            ]]),
            'graph.facebook.com/*/555*' => Http::response(['reactions' => ['summary' => ['total_count' => 321]], 'comments' => ['summary' => ['total_count' => 45]]]),
        ]);
        $m = app(FacebookMetricsFetcher::class)->fetch($live, $video);
        $this->assertSame([4200, 7000, 9000, 321, 45, 31, 23.5], [$m['views'], $m['reach'], $m['impressions'], $m['reactions'], $m['comments'], $m['shares'], $m['avg_watch_seconds']]);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer EAAB-secret-777') && ! str_contains($r->url(), 'secret'));

        // Thiếu quyền read_insights → vẫn có cảm xúc/bình luận + cảnh báo
        $video = $this->published(['social_account_id' => $live->id, 'post_id' => '556']);
        Http::fake([
            'graph.facebook.com/*/556/video_insights*' => Http::response(['error' => ['code' => 10, 'message' => 'requires read_insights']], 403),
            'graph.facebook.com/*/556*' => Http::response(['reactions' => ['summary' => ['total_count' => 12]], 'comments' => ['summary' => ['total_count' => 3]]]),
        ]);
        $data = app(\App\Services\Marketing\PostMetricsService::class)->sync($video);
        $this->assertSame(12, $data['reactions']);
        $this->assertStringContainsString('read_insights', $video->fresh()->metrics_error);
        $this->assertStringNotContainsString('secret', (string) $video->fresh()->metrics_error);

        // Token hết hạn → lưu lỗi, không có ảnh chụp mới
        $video = $this->published(['social_account_id' => $live->id, 'post_id' => '557']);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 190, 'message' => 'expired']], 400)]);
        $before = PostMetric::withoutGlobalScopes()->count();
        $this->assertNull(app(\App\Services\Marketing\PostMetricsService::class)->sync($video));
        $this->assertSame($before, PostMetric::withoutGlobalScopes()->count());
        $this->assertStringContainsString('hết hạn', $video->fresh()->metrics_error);
    }

    public function test_campaign_kpis_progress_costs_and_achievement_alert(): void
    {
        $campaign = Campaign::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Tết 2027', 'status' => 'active',
            'start_at' => now()->subDays(10), 'end_at' => now()->addDays(10), 'owner_id' => $this->users['team_leader']->id,
        ]);

        // Quyền
        $this->actingAs($this->users['marketer'])->post("/campaigns/{$campaign->id}/kpis", ['metric' => 'views', 'target' => 100])->assertForbidden();

        $this->actingAs($this->users['manager'])->post("/campaigns/{$campaign->id}/kpis", ['metric' => 'views', 'target' => '1.000'])->assertRedirect();
        $this->actingAs($this->users['manager'])->post("/campaigns/{$campaign->id}/kpis", ['metric' => 'leads', 'target' => 10])->assertRedirect();
        $this->actingAs($this->users['manager'])->post("/campaigns/{$campaign->id}/kpis", ['metric' => 'revenue', 'target' => '50.000.000'])->assertRedirect();
        $this->actingAs($this->users['manager'])->post("/campaigns/{$campaign->id}/kpis", ['metric' => 'custom', 'target' => 5])->assertSessionHasErrors('label');
        $this->actingAs($this->users['manager'])->put("/campaigns/{$campaign->id}/spend", ['ad_spend' => '1.000.000'])->assertRedirect();
        $this->assertSame(1000.0, CampaignKpi::withoutGlobalScopes()->where('metric', 'views')->first()->target);

        $leads = CampaignKpi::withoutGlobalScopes()->where('metric', 'leads')->first();
        $this->actingAs($this->users['team_leader'])->put("/campaigns/{$campaign->id}/kpis/{$leads->id}", ['target' => 10, 'manual_actual' => 3])->assertRedirect();
        $revenue = CampaignKpi::withoutGlobalScopes()->where('metric', 'revenue')->first();
        $this->actingAs($this->users['manager'])->put("/campaigns/{$campaign->id}/kpis/{$revenue->id}", ['target' => '50.000.000', 'manual_actual' => '20.000.000'])->assertRedirect();

        $perf = CampaignPerformance::build($campaign->fresh());
        $row = fn ($m) => $perf['kpis']->firstWhere('model.metric', $m);
        $this->assertEqualsWithDelta(50.0, $perf['pace'], 3.0);
        $this->assertSame(30.0, $row('leads')['progress']);
        $this->assertSame('behind', $row('leads')['status']); // 30% < ~49% - 10
        $this->assertSame(333333, $row('leads')['cost_per']); // 1.000.000đ / 3 khách
        $this->assertSame(20.0, $perf['roas']);
        $this->assertSame(0.0, $row('views')['actual']); // chưa có bài đăng nào

        // Bài đăng của chiến dịch có lượt xem → KPI tự động đạt → báo 1 lần
        $video = $this->published(['campaign_id' => $campaign->id]);
        $this->travel(3)->days();
        $this->artisan('metrics:sync')->assertSuccessful();
        $views = CampaignKpi::withoutGlobalScopes()->where('metric', 'views')->first();
        $this->assertNotNull($views->achieved_at);
        $alerts = fn () => DatabaseNotification::query()->where('data->kind', 'kpi_achieved')->count();
        $this->assertGreaterThan(0, $alerts());
        $this->assertTrue($this->users['team_leader']->fresh()->notifications()->where('data->kind', 'kpi_achieved')->exists());
        $sent = $alerts();
        $this->travel(2)->hours();
        $this->artisan('metrics:sync')->assertSuccessful();
        $this->assertSame($sent, $alerts());

        $this->actingAs($this->users['marketer'])->get("/campaigns/{$campaign->id}")->assertOk()
            ->assertSee('KPI &amp; hiệu quả', false)->assertSee('Đạt mục tiêu')->assertSee('Chậm tiến độ')->assertDontSee('+ Thêm');
        $this->actingAs($this->users['manager'])->get("/campaigns/{$campaign->id}")->assertOk()->assertSee('+ Thêm');

        // KPI được đưa vào prompt lập kế hoạch của chiến dịch
        $plan = \App\Models\AiPlan::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'campaign_id' => $campaign->id, 'title' => 'P', 'input' => ['objective' => 'x', 'campaign_id' => $campaign->id],
            'status' => 'generating', 'requested_by' => $this->users['manager']->id,
        ]);
        $this->assertStringContainsString('kpi_targets', PromptBuilder::planPrompt($plan, collect(), null));

        // KPI của chiến dịch khác tổ chức: không sửa được qua chiến dịch này
        $other = Campaign::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'Khác', 'status' => 'active']);
        $this->actingAs($this->users['manager'])->put("/campaigns/{$other->id}/kpis/{$leads->id}", ['target' => 1])->assertNotFound();
        $this->actingAs($this->users['manager'])->delete("/campaigns/{$campaign->id}/kpis/{$leads->id}")->assertRedirect();
        $this->assertNull(CampaignKpi::withoutGlobalScopes()->find($leads->id));
    }
}
