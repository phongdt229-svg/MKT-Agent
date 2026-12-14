<?php

namespace Tests\Feature;

use App\Support\CostEstimator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class CostEstimateTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'studio.video.gemini.usd_per_second' => ['360p' => 0.023, '720p' => 0.07, '1080p' => 0.104, '4k' => 0.209],
            'studio.video.gemini.max_seconds' => 150,
            'studio.video.gemini.max_usd_per_video' => 15,
        ]);
    }

    public function test_estimates_script_tokens_and_video_seconds(): void
    {
        // 2 phút 720p: 15 cảnh × 8 giây = 120 giây × $0,07 = $8,40 mỗi lần làm phim
        $r = CostEstimator::estimate(['videos' => 10, 'seconds' => 120, 'resolution' => '720p',
            'model' => 'gemini-3.5-flash-lite', 'script_runs' => 2, 'render_runs' => 1]);

        $this->assertSame(15, $r['scenes']);
        $this->assertSame(120, $r['billed_seconds']);
        $this->assertEqualsWithDelta(8.40, $r['video_per_video'], 0.0001);
        $this->assertEqualsWithDelta(84.0, $r['video_total'], 0.0001);
        // 1 lần viết: 1800 token vào × 0,30 + (350 + 220×15) token ra × 2,50 (USD / 1M) = 0,009665
        $this->assertEqualsWithDelta(0.009665, $r['script_once'], 0.000001);
        $this->assertEqualsWithDelta(0.009665 * 2 * 10, $r['script_total'], 0.000001);
        $this->assertEqualsWithDelta($r['script_total'] + $r['video_total'], $r['total'], 0.0001);
        $this->assertSame([], $r['warnings']);
    }

    public function test_short_clip_is_billed_at_least_three_seconds_and_limits_are_warned(): void
    {
        $short = CostEstimator::estimate(['videos' => 1, 'seconds' => 2, 'resolution' => '360p',
            'model' => 'gemini-3.5-flash-lite', 'script_runs' => 1, 'render_runs' => 1]);
        $this->assertSame(1, $short['scenes']);
        $this->assertSame(3, $short['billed_seconds']);

        $long = CostEstimator::estimate(['videos' => 1, 'seconds' => 300, 'resolution' => '4k',
            'model' => 'gemini-3.5-flash-lite', 'script_runs' => 1, 'render_runs' => 1]);
        $this->assertCount(2, $long['warnings']); // vượt 150 giây và vượt $15 mỗi video
    }

    public function test_page_calculates_without_calling_ai_and_respects_permissions(): void
    {
        Http::preventStrayRequests();
        $this->setUpOrganization();

        $this->actingAs($this->users['marketer'])
            ->get('/cost-estimate?videos=10&seconds=120&resolution=720p&model=gemini-3.5-flash-lite&script_runs=1&render_runs=1')
            ->assertOk()->assertSee('Ước tính chi phí')->assertSee('$84,10'); // 84 + 0,0097×10
        $this->actingAs($this->users['auditor'])->get('/cost-estimate')->assertOk();
        $this->actingAs($this->users['manager'])->get('/cost-estimate?model=khong-co')->assertSessionHasErrors('model');
        $this->actingAs($this->users['reviewer'])->get('/cost-estimate')->assertForbidden();
    }
}
