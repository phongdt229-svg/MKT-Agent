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

/** Làm phim miễn phí bằng Zhipu CogVideoX-Flash — mọi gọi API đều giả lập (không gọi Zhipu thật). */
class ZhipuVideoTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private SocialAccount $fanpage;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Http::preventStrayRequests();
        config([
            'studio.video.driver' => 'zhipu',
            'studio.video.zhipu.api_key' => 'zp-test-key',
            'studio.video.zhipu.base_url' => 'https://open.bigmodel.cn/api/paas/v4',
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

    public function test_renders_free_video_scene_by_scene(): void
    {
        $n = 0;
        Http::fake([
            'open.bigmodel.cn/api/paas/v4/videos/generations' => function () use (&$n) {
                return Http::response(['id' => 'task-'.(++$n), 'task_status' => 'PROCESSING']);
            },
            'open.bigmodel.cn/api/paas/v4/async-result/*' => Http::sequence()
                ->push(['task_status' => 'PROCESSING'])
                ->whenEmpty(Http::response(['task_status' => 'SUCCESS', 'video_result' => [['url' => 'https://cdn.example.com/clip.mp4']]])),
            'cdn.example.com/*' => Http::response('FAKE-MP4'),
        ]);

        $video = $this->createVideo();
        $scenes = count($video->script['scenes']);

        $this->assertSame('pending_approval', $video->status, (string) $video->last_error);
        $this->assertFalse($video->video_is_mock);
        $this->assertSame('zhipu', $video->video_clips['provider']);
        $this->assertCount($scenes, collect($video->video_clips['clips'])->where('status', 'done'));
        $this->assertSame(0.0, (float) $video->video_cost_usd);
        Storage::disk('public')->assertExists("studio/{$video->id}/v{$video->script_version}/scene-01.mp4");
        $this->assertSame('FAKE-MP4', Storage::disk('public')->get("studio/{$video->id}/v{$video->script_version}/scene-01.mp4"));

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/videos/generations')
            && $r->hasHeader('Authorization', 'Bearer zp-test-key')
            && $r['model'] === 'cogvideox-flash'
            && mb_strlen($r['prompt']) <= 500);
        // Link CDN không được nhận key
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'cdn.example.com') && $r->hasHeader('Authorization'));

        $this->get(route('studio.show', $video))->assertOk()->assertSee('miễn phí');
    }

    public function test_waits_on_rate_limit_and_reports_failed_task(): void
    {
        Http::fake([
            'open.bigmodel.cn/api/paas/v4/videos/generations' => Http::sequence()
                ->push(['error' => ['code' => '1302', 'message' => 'Too many requests']], 429)
                ->whenEmpty(Http::response(['id' => 'task-x'])),
            'open.bigmodel.cn/api/paas/v4/async-result/*' => Http::response(['task_status' => 'FAIL']),
        ]);

        $video = $this->createVideo();

        // 429 không làm hỏng lượt làm phim: app chờ rồi gửi lại; sau đó tác vụ FAIL → báo lỗi dễ hiểu
        $this->assertSame('script_ready', $video->status);
        $this->assertStringContainsString('Zhipu không tạo được cảnh 1', (string) $video->last_error);
        $this->assertSame('pending', $video->video_clips['clips'][0]['status']);
    }

    public function test_missing_key_gives_clear_error(): void
    {
        config(['studio.video.zhipu.api_key' => null]);

        $video = $this->createVideo();

        $this->assertSame('script_ready', $video->status);
        $this->assertStringContainsString('ZHIPU_API_KEY', (string) $video->last_error);
        Http::assertNothingSent();
    }
}
