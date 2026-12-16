<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\SocialAccount;
use App\Models\VideoProject;
use App\Services\Studio\Video\GeminiVideoGenerator;
use App\Support\VideoStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

/** Lưu video trên kho đám mây (R2) — dùng disk giả lập, không gọi Cloudflare thật. */
class CloudVideoStorageTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private const CDN = 'https://cdn.example.com';

    private SocialAccount $fanpage;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('public', ['url' => 'http://localhost/storage']);
        Storage::fake('r2', ['url' => self::CDN]);
        config([
            'studio.storage_disk' => 'r2',
            'filesystems.disks.r2.url' => self::CDN,
            'filesystems.disks.r2.bucket' => 'mkt-videos',
            'studio.video.driver' => 'gemini',
            'studio.video.gemini.api_key' => 'test-key',
            'studio.video.ffmpeg' => 'khong-co-ffmpeg-xyz',
        ]);
        $this->setUpOrganization();
        foreach (['script_writer', 'video_producer', 'fanpage_manager'] as $code) {
            Agent::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'code' => $code, 'name' => $code, 'role' => $code,
                'provider_id' => $this->mockProvider->id, 'enabled' => true]);
        }
        $this->fanpage = SocialAccount::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'Fanpage', 'page_id' => '123',
            'mode' => 'mock', 'enabled' => true]);
    }

    private function fakeGemini(string $bytes = 'FAKE-MP4'): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['status' => 'completed', 'steps' => [
            ['type' => 'model_output', 'content' => [['type' => 'video', 'mime_type' => 'video/mp4', 'data' => base64_encode($bytes)]]],
        ]])]);
    }

    private function createVideo(): VideoProject
    {
        $this->actingAs($this->users['marketer'])->post('/studio', [
            'title' => 'Video ra mắt', 'brief' => 'Giới thiệu sản phẩm mới.', 'duration_seconds' => 120,
            'social_account_id' => $this->fanpage->id, 'auto_render' => '1',
        ])->assertRedirect();

        return VideoProject::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_scenes_are_saved_to_cloud_not_server_disk(): void
    {
        $this->fakeGemini();
        $video = $this->createVideo();

        $this->assertSame('pending_approval', $video->status, (string) $video->last_error);
        $clip = $video->video_clips['clips'][0];
        $this->assertSame(VideoStorage::dir($video->id, $video->script_version).'/scene-01.mp4', $clip['path']);
        $this->assertMatchesRegularExpression('#^studio/\d+-[a-f0-9]{12}/v\d+/scene-01\.mp4$#', $clip['path']); // thư mục có mã khó đoán
        Storage::disk('r2')->assertExists($clip['path']);
        $this->assertSame('FAKE-MP4', Storage::disk('r2')->get($clip['path']));
        $this->assertStringStartsWith(self::CDN.'/', $clip['url']);
        $this->assertSame([], Storage::disk('public')->allFiles()); // server không giữ file video
    }

    public function test_merge_runs_in_temp_folder_and_uploads_final_to_cloud(): void
    {
        $ffmpeg = env('FFMPEG_PATH', 'ffmpeg');
        if (! GeminiVideoGenerator::ffmpegAvailable($ffmpeg)) {
            $this->markTestSkipped('Máy chưa cài ffmpeg.');
        }
        config(['studio.video.ffmpeg' => $ffmpeg]);
        $sample = tempnam(sys_get_temp_dir(), 'clip').'.mp4';
        (new \Symfony\Component\Process\Process([$ffmpeg, '-y', '-f', 'lavfi', '-i', 'testsrc=size=320x180:rate=24:duration=1',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=1', '-shortest', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', $sample]))->mustRun();
        $this->fakeGemini(file_get_contents($sample));
        @unlink($sample);
        $tmpBefore = glob(storage_path('app/tmp/video-*')) ?: [];

        $video = $this->createVideo();

        $final = VideoStorage::dir($video->id, $video->script_version).'/final.mp4';
        Storage::disk('r2')->assertExists($final);
        $this->assertStringStartsWith(self::CDN.'/'.$final.'?v=', $video->video_url);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame($tmpBefore, glob(storage_path('app/tmp/video-*')) ?: []); // thư mục tạm đã dọn

        // Đăng fanpage thật: Facebook tự tải video qua link đám mây (server không phải upload lại)
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '555'])]);
        $this->fanpage->update(['mode' => 'live', 'access_token' => 'tok']);
        $this->actingAs($this->users['manager'])->post(route('studio.decide', $video), ['action' => 'approve'])->assertSessionHas('success');
        $this->assertSame('published', $video->fresh()->status);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/123/videos') && ($r['file_url'] ?? null) === $video->video_url);
    }

    public function test_move_command_copies_old_videos_then_deletes_local_only_when_asked(): void
    {
        $video = VideoProject::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'title' => 'Video cũ', 'brief' => 'x',
            'status' => 'published', 'script_version' => 1]);
        $local = Storage::disk('public');
        $local->put("studio/{$video->id}/v1/scene-01.mp4", 'SCENE-1');
        $local->put("studio/{$video->id}/v1/final.mp4", 'FINAL');
        $video->forceFill([
            'video_clips' => ['version' => 1, 'clips' => [['status' => 'done', 'seconds' => 8, 'path' => "studio/{$video->id}/v1/scene-01.mp4",
                'url' => $local->url("studio/{$video->id}/v1/scene-01.mp4")]]],
            'video_url' => $local->url("studio/{$video->id}/v1/final.mp4").'?v=123',
        ])->save();
        $newDir = VideoStorage::dir($video->id, 1);

        $this->artisan('video:move-to-cloud', ['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('[Xem trước] 1 video · 2 file');
        $this->assertSame([], Storage::disk('r2')->allFiles());

        $this->artisan('video:move-to-cloud')->assertSuccessful()->expectsOutputToContain('1 video · 2 file');
        $video->refresh();
        $this->assertSame('SCENE-1', Storage::disk('r2')->get("{$newDir}/scene-01.mp4"));
        $this->assertSame('FINAL', Storage::disk('r2')->get("{$newDir}/final.mp4"));
        $this->assertSame(self::CDN."/{$newDir}/final.mp4", $video->video_url);
        $this->assertSame("{$newDir}/scene-01.mp4", $video->video_clips['clips'][0]['path']);
        $local->assertExists("studio/{$video->id}/v1/final.mp4"); // chưa yêu cầu xóa → vẫn giữ

        $local->put("studio/{$video->id}/v1/khong-co-ban-sao.mp4", 'X');
        $this->artisan('video:move-to-cloud', ['--delete-local' => true])->assertSuccessful()->expectsOutputToContain('Đã xóa 2 file');
        $local->assertMissing("studio/{$video->id}/v1/final.mp4");
        $local->assertExists("studio/{$video->id}/v1/khong-co-ban-sao.mp4"); // chưa có trên đám mây → không xóa

        config(['studio.storage_disk' => 'public']);
        $this->artisan('video:move-to-cloud')->assertFailed();
    }

    public function test_settings_page_shows_storage_and_checks_connection(): void
    {
        $this->actingAs($this->users['admin'])->get('/admin/video-settings')->assertOk()
            ->assertSee('Nơi lưu file video')->assertSee('Kho đám mây')->assertSee(self::CDN);
        $this->post('/admin/video-settings/storage-test')->assertRedirect()
            ->assertSessionHas('storage_check', fn ($r) => $r['ok'] === true);
        $this->assertSame([], Storage::disk('r2')->allFiles('studio/_healthcheck')); // file thử đã xóa

        $this->actingAs($this->users['manager'])->post('/admin/video-settings/storage-test')->assertForbidden();

        config(['studio.storage_disk' => 'public']);
        $this->actingAs($this->users['admin'])->get('/admin/video-settings')->assertOk()->assertSee('Ổ cứng server');
    }
}
