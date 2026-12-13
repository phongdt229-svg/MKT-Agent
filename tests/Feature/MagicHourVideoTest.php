<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\SocialAccount;
use App\Models\VideoProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

/** Làm phim bằng Magic Hour — mọi gọi API đều giả lập (không gọi Magic Hour thật, không tốn credit). */
class MagicHourVideoTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private SocialAccount $fanpage;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Http::preventStrayRequests();
        config([
            'studio.video.driver' => 'magichour',
            'studio.video.magichour.api_key' => 'mhk_test',
            'studio.video.magichour.base_url' => 'https://api.magichour.ai',
            'studio.video.magichour.model' => 'ltx-2.5',
            'studio.video.magichour.resolution' => '480p',
            'studio.video.magichour.max_credits_per_video' => 600,
            'studio.video.ffmpeg' => 'khong-co-ffmpeg-xyz',
        ]);
        $this->setUpOrganization();
        foreach (['script_writer', 'video_producer', 'fanpage_manager'] as $code) {
            Agent::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'code' => $code, 'name' => $code, 'role' => $code,
                'provider_id' => $this->mockProvider->id, 'enabled' => true,
            ]);
        }
        $this->fanpage = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage Test', 'page_id' => 'demo', 'mode' => 'mock', 'enabled' => true,
        ]);
    }

    private function createVideo(int $seconds = 10): VideoProject
    {
        $this->actingAs($this->users['marketer'])->post('/studio', [
            'title' => 'Video thử 10 giây', 'brief' => 'Giới thiệu sản phẩm mới.', 'duration_seconds' => $seconds,
            'social_account_id' => $this->fanpage->id, 'auto_render' => '1',
        ])->assertRedirect();

        return VideoProject::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_renders_video_with_free_model_and_records_credits(): void
    {
        $n = 0;
        Http::fake([
            'api.magichour.ai/v1/text-to-video' => function () use (&$n) {
                return Http::response(['id' => 'vid-'.(++$n), 'credits_charged' => 120]);
            },
            'api.magichour.ai/v1/video-projects/*' => Http::sequence()
                ->push(['status' => 'rendering', 'downloads' => [], 'error' => null])
                ->whenEmpty(Http::response(['status' => 'complete', 'credits_charged' => 120, 'error' => null,
                    'downloads' => [['url' => 'https://videos.magichour.example/out.mp4', 'expires_at' => '2026-12-11T00:00:00Z']]])),
            'videos.magichour.example/*' => Http::response('FAKE-MP4'),
        ]);

        $video = $this->createVideo();
        $scenes = count($video->script['scenes']);

        $this->assertSame('pending_approval', $video->status, (string) $video->last_error);
        $this->assertSame('magichour', $video->video_clips['provider']);
        $this->assertCount($scenes, collect($video->video_clips['clips'])->where('status', 'done'));
        $this->assertSame(120 * $scenes, $video->video_clips['credits']);
        $this->assertSame(0.0, (float) $video->video_cost_usd);
        $this->assertSame('FAKE-MP4', Storage::disk('public')->get("studio/{$video->id}/v{$video->script_version}/scene-01.mp4"));

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/text-to-video')
            && $r->hasHeader('Authorization', 'Bearer mhk_test')
            && $r->hasHeader('Idempotency-Key')
            && $r['model'] === 'ltx-2.5' && $r['resolution'] === '480p' && $r['aspect_ratio'] === '16:9'
            && is_int($r['end_seconds']) && $r['style']['prompt'] !== '');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'videos.magichour.example') && $r->hasHeader('Authorization'));

        $this->get(route('studio.show', $video))->assertOk()->assertSee('Magic Hour')->assertSee('credit');
    }

    public function test_out_of_credits_gives_clear_error(): void
    {
        Http::fake(['api.magichour.ai/*' => Http::response([
            'code' => 'insufficient_credits', 'message' => 'Not enough credits', 'credits_required' => 240, 'credits_available' => 100,
        ], 402)]);

        $video = $this->createVideo();

        $this->assertSame('script_ready', $video->status);
        $this->assertStringContainsString('Hết credit Magic Hour: cần 240, còn 100', (string) $video->last_error);
    }

    public function test_blocks_long_video_over_credit_cap_without_calling_api(): void
    {
        Http::fake();
        $video = $this->createVideo(120); // 120 giây × 24 = 2.880 credit > 600

        $this->assertSame('script_ready', $video->status);
        $this->assertStringContainsString('MAGICHOUR_VIDEO_MAX_CREDITS', (string) $video->last_error);
        Http::assertNothingSent();
    }

    public function test_worker_uses_provider_recorded_when_render_started(): void
    {
        Http::fake();
        $video = $this->createVideo(); // hết credit giả lập không cần: Http::fake() trả 200 rỗng → không có mã video
        $this->assertSame('magichour', $video->video_provider);

        // Cấu hình .env đổi sau khi bấm "Làm phim" (worker cũ) → vẫn phải dùng dịch vụ đã ghi trên video
        config(['studio.video.driver' => 'gemini']);
        $this->assertInstanceOf(\App\Services\Studio\Video\MagicHourVideoGenerator::class,
            app(\App\Services\Studio\StudioService::class)->videoGenerator($video->video_provider));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'googleapis.com'));
    }
}
