<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\SocialAccount;
use App\Models\VideoProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use App\Support\VideoStorage;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class GeminiVideoTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private SocialAccount $fanpage;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config([
            'studio.video.driver' => 'gemini',
            'studio.video.gemini.api_key' => 'test-key',
            'studio.video.gemini.max_usd_per_video' => 15,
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

    private function fakeGemini(int $status = 200): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => $status === 200
            ? Http::response(['status' => 'completed', 'steps' => [
                ['type' => 'user_input', 'content' => [['type' => 'text', 'text' => '...']]],
                ['type' => 'model_output', 'content' => [['type' => 'video', 'mime_type' => 'video/mp4', 'data' => base64_encode('FAKE-MP4')]]],
            ]])
            : Http::response(['error' => ['message' => 'API key not valid']], $status)]);
    }

    private function createVideo(): VideoProject
    {
        $this->actingAs($this->users['marketer'])->post('/studio', [
            'title' => 'Video ra mắt', 'brief' => 'Giới thiệu sản phẩm mới.', 'duration_seconds' => 120,
            'social_account_id' => $this->fanpage->id, 'auto_render' => '1',
        ])->assertRedirect();

        return VideoProject::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_renders_every_scene_with_gemini_and_waits_for_approval(): void
    {
        $this->fakeGemini();
        $video = $this->createVideo();
        $scenes = count($video->script['scenes']);

        $this->assertSame('pending_approval', $video->status, (string) $video->last_error);
        $this->assertFalse($video->video_is_mock);
        $this->assertNull($video->video_url); // không có ffmpeg → chưa ghép
        $this->assertCount($scenes, collect($video->video_clips['clips'])->where('status', 'done'));
        $this->assertStringContainsString('ffmpeg', $video->video_clips['merge_note']);
        $this->assertGreaterThan(0, (float) $video->video_cost_usd);
        Storage::disk('public')->assertExists(VideoStorage::dir($video->id, $video->script_version).'/scene-01.mp4');

        Http::assertSentCount($scenes);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1beta/interactions')
            && $r->hasHeader('x-goog-api-key', 'test-key')
            && $r['model'] === 'gemini-omni-1.2-flash'
            && $r['response_format']['aspect_ratio'] === '16:9'
            && preg_match('/^\d+s$/', $r['response_format']['duration'])
            && str_contains($r['input'], 'Vietnamese voiceover'));

        $this->get(route('studio.show', $video))->assertOk()->assertSee('clipPlayer', false);

        // Đăng lên fanpage THẬT bị chặn vì chưa ghép thành 1 file
        $this->fanpage->update(['mode' => 'live', 'access_token' => 'tok']);
        $this->actingAs($this->users['manager'])->post(route('studio.decide', $video), ['action' => 'approve'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'ffmpeg'));
        $this->assertSame('pending_approval', $video->fresh()->status);
    }

    /** Ghép thật bằng ffmpeg (bỏ qua nếu máy không có ffmpeg). */
    public function test_scenes_are_merged_into_one_file_with_ffmpeg(): void
    {
        $ffmpeg = env('FFMPEG_PATH', 'ffmpeg');
        if (! \App\Services\Studio\Video\GeminiVideoGenerator::ffmpegAvailable($ffmpeg)) {
            $this->markTestSkipped('Máy chưa cài ffmpeg.');
        }
        config(['studio.video.ffmpeg' => $ffmpeg]);

        // 1 đoạn mp4 thật (1 giây, có tiếng) để giả làm kết quả Gemini trả về
        $sample = tempnam(sys_get_temp_dir(), 'clip').'.mp4';
        (new \Symfony\Component\Process\Process([$ffmpeg, '-y', '-f', 'lavfi', '-i', 'testsrc=size=640x360:rate=24:duration=1',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=1', '-shortest', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', $sample]))->mustRun();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['status' => 'completed', 'steps' => [
            ['type' => 'model_output', 'content' => [['type' => 'video', 'mime_type' => 'video/mp4', 'data' => base64_encode(file_get_contents($sample))]]],
        ]])]);
        @unlink($sample);

        $video = $this->createVideo();
        $scenes = count($video->script['scenes']);

        $this->assertSame('pending_approval', $video->status, (string) $video->last_error);
        $final = VideoStorage::dir($video->id, $video->script_version).'/final.mp4';
        Storage::disk('public')->assertExists($final);
        $this->assertStringStartsWith(Storage::disk('public')->url($final).'?v=', $video->video_url);
        $this->assertNull($video->video_clips['merge_note']);

        $probe = new \Symfony\Component\Process\Process([preg_replace('/ffmpeg(.exe)?$/i', 'ffprobe$1', $ffmpeg), '-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', Storage::disk('public')->path($final)]);
        $probe->mustRun();
        $this->assertEqualsWithDelta($scenes, (float) trim($probe->getOutput()), 1.0); // mỗi cảnh 1 giây

        // Đăng fanpage thật giờ được phép (đã có 1 file)
        Http::fake(['graph-video.facebook.com/*' => Http::response(['id' => '777'])]);
        $this->fanpage->update(['mode' => 'live', 'access_token' => 'tok']);
        $this->actingAs($this->users['manager'])->post(route('studio.decide', $video), ['action' => 'approve'])->assertSessionHas('success');
        $this->assertSame('published', $video->fresh()->status);
        $this->assertSame('777', $video->fresh()->post_id);
    }

    public function test_local_video_file_is_uploaded_directly_to_facebook(): void
    {
        Http::fake(['graph-video.facebook.com/*' => Http::response(['id' => '555'])]);
        Storage::disk('public')->put('studio/9/v1/final.mp4', 'FAKE-MP4-BYTES');
        $live = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage thật', 'page_id' => '12345', 'mode' => 'live',
            'access_token' => 'EAAB-secret', 'enabled' => true,
        ]);
        $video = VideoProject::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'T', 'brief' => 'B', 'status' => 'publishing',
            'script' => ['title' => 'Tiêu đề'], 'caption' => 'Xin chào', 'hashtags' => ['#a'],
            'video_url' => Storage::disk('public')->url('studio/9/v1/final.mp4'), 'video_is_mock' => false,
            'social_account_id' => $live->id,
        ]);

        $result = app(\App\Services\Studio\Publishing\FacebookPublisher::class)->publish($live, $video);

        $this->assertSame('555', $result->postId);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://graph-video.facebook.com/')
            && str_contains($r->url(), '/12345/videos')
            && $r->isMultipart()
            && $r->hasFile('source', null, 'final.mp4') && str_contains($r->body(), 'FAKE-MP4-BYTES')
            && $r->hasHeader('Authorization', 'Bearer EAAB-secret'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->body(), 'file_url'));
    }

    /** Biên kịch AI viết kịch bản bằng Gemini (cổng tương thích OpenAI), dùng chung GEMINI_API_KEY. */
    public function test_script_writer_can_use_gemini_with_shared_env_key(): void
    {
        config(['ai.gemini.api_key' => 'env-gemini-key', 'studio.video.driver' => 'mock', 'studio.video.mock_render_seconds' => 0]);
        $provider = \App\Models\AiProvider::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Google Gemini', 'type' => 'gemini',
            'default_model' => 'gemini-4-hydrogen', 'enabled' => true,
        ]);
        Agent::withoutGlobalScopes()->where('code', 'script_writer')->update(['provider_id' => $provider->id, 'model' => null]);

        $script = ['title' => 'Quà Tết An Khang', 'logline' => 'Món quà ý nghĩa', 'caption' => 'Tết này tặng gì?', 'hashtags' => ['#Tet'],
            'scenes' => [['duration_seconds' => 8, 'visual' => 'Gia đình quây quần', 'voiceover' => 'Tết đến rồi', 'on_screen_text' => 'TẾT 2027']]];
        Http::fake(['generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
            'model' => 'gemini-4-hydrogen',
            'choices' => [['message' => ['role' => 'assistant', 'content' => json_encode($script, JSON_UNESCAPED_UNICODE)], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 4000, 'completion_tokens' => 1500, 'total_tokens' => 7500], // 2000 token "suy nghĩ"
        ])]);

        $video = $this->createVideo();

        $this->assertSame('Quà Tết An Khang', $video->script['title'], (string) $video->last_error);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions'
            && $r->hasHeader('Authorization', 'Bearer env-gemini-key')
            && $r['model'] === 'gemini-4-hydrogen');

        $run = \App\Models\AiRun::withoutGlobalScopes()->where('video_project_id', $video->id)->firstOrFail();
        $this->assertSame('gemini-4-hydrogen', $run->model);
        $this->assertSame(4000, $run->input_tokens);
        $this->assertSame(3500, $run->output_tokens); // 1500 + 2000 token suy nghĩ (vẫn bị tính phí)
        $this->assertEqualsWithDelta((4000 * 1.5 + 3500 * 7.5) / 1e6, (float) $run->estimated_cost, 0.000001);
        $this->assertSame('dùng GEMINI_API_KEY trong .env', $provider->maskedKey());
    }

    public function test_gemini_flash_price_changes_on_2027_01_01(): void
    {
        $this->travelTo('2026-12-31 12:00');
        $this->assertSame(0.0045, \App\Services\Ai\ProviderManager::estimateCost('gemini-3.8-flash', 1000, 1000));
        $this->travelTo('2027-01-01 00:01');
        $this->assertSame(0.009, \App\Services\Ai\ProviderManager::estimateCost('gemini-3.8-flash', 1000, 1000));
    }

    public function test_budget_limit_blocks_before_any_request(): void
    {
        $this->fakeGemini();
        config(['studio.video.gemini.max_usd_per_video' => 0.5]);
        $video = $this->createVideo();

        $this->assertSame('script_ready', $video->status);
        $this->assertStringContainsString('GEMINI_VIDEO_MAX_USD', $video->last_error);
        Http::assertNothingSent();
    }

    public function test_bad_key_shows_clear_error_and_missing_key_is_reported(): void
    {
        $this->fakeGemini(403);
        $video = $this->createVideo();
        $this->assertSame('script_ready', $video->status);
        $this->assertStringContainsString('Key Gemini không hợp lệ', $video->last_error);
        $this->assertSame('pending', $video->video_clips['clips'][0]['status']); // làm lại sẽ tiếp tục, không kẹt

        config(['studio.video.gemini.api_key' => null]);
        $this->post(route('studio.render', $video));
        $this->assertStringContainsString('GEMINI_API_KEY', $video->fresh()->last_error);
    }

    public function test_overloaded_gemini_is_retried_automatically_without_double_charge(): void
    {
        config(['studio.video.gemini.retry_wait_seconds' => 0]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'gemini-omni-1.2-flash is currently experiencing high demand']], 503)
            ->push(['error' => ['message' => 'high demand']], 503)
            ->whenEmpty(Http::response(['status' => 'completed', 'steps' => [
                ['type' => 'model_output', 'content' => [['type' => 'video', 'mime_type' => 'video/mp4', 'data' => base64_encode('FAKE-MP4')]]],
            ]]))]);

        $video = $this->createVideo();
        $scenes = count($video->script['scenes']);

        $this->assertSame('pending_approval', $video->status, (string) $video->last_error);
        Http::assertSentCount($scenes + 2);                                  // 2 lần bị từ chối + mỗi cảnh 1 lần thành công
        $this->assertSame($scenes, \App\Models\VideoUsage::where('video_project_id', $video->id)->count()); // chỉ tính tiền cảnh đã tạo
    }

    public function test_overload_gives_up_after_three_retries(): void
    {
        config(['studio.video.gemini.retry_wait_seconds' => 0]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'high demand']], 503)]);

        $video = $this->createVideo();

        $this->assertSame('script_ready', $video->status);
        $this->assertStringContainsString('quá tải (503)', (string) $video->last_error);
        Http::assertSentCount(4);
        $this->assertSame(0.0, (float) $video->video_cost_usd);
    }
}
