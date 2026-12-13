<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Approval;
use App\Models\MediaAsset;
use App\Models\SocialAccount;
use App\Models\VideoProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

/** Clip tự làm (Google Flow, CapCut, điện thoại…) cho từng cảnh → ghép → gửi duyệt. Không gọi dịch vụ AI làm phim. */
class StudioOwnClipsTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private SocialAccount $fanpage;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        Storage::fake('public');
        config(['media.disk' => 'local', 'studio.video.ffmpeg' => 'ffmpeg-khong-ton-tai-'.uniqid(), 'studio.video.driver' => 'mock']);
        $this->setUpOrganization();
        foreach (['script_writer' => 'Biên kịch AI', 'video_producer' => 'Đạo diễn phim AI', 'fanpage_manager' => 'Quản lý Fanpage'] as $code => $name) {
            Agent::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'code' => $code, 'name' => $name, 'role' => $name,
                'provider_id' => $this->mockProvider->id, 'enabled' => true,
            ]);
        }
        $this->fanpage = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage Test', 'page_id' => 'demo', 'mode' => 'mock', 'enabled' => true,
        ]);
    }

    private function scriptOnlyVideo(int $seconds = 30): VideoProject
    {
        $this->actingAs($this->users['marketer'])->post('/studio', [
            'title' => 'Video tự quay', 'brief' => 'Giới thiệu quán cà phê mới mở.', 'duration_seconds' => $seconds,
            'social_account_id' => $this->fanpage->id,
        ])->assertRedirect();
        $video = VideoProject::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('script_ready', $video->status);

        return $video;
    }

    private function clip(string $name = 'canh.mp4'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 200, 'video/mp4');
    }

    public function test_upload_clip_per_scene_then_finish_sends_for_approval(): void
    {
        $video = $this->scriptOnlyVideo(30);
        $scenes = count($video->script['scenes']);
        $this->assertGreaterThan(1, $scenes);

        // chưa đủ clip → không ghép được
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/clips/1", ['clip' => $this->clip()])->assertRedirect();
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/clips-finish")->assertSessionHas('error');
        $this->assertSame('script_ready', $video->fresh()->status);

        for ($i = 2; $i <= $scenes; $i++) {
            $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/clips/{$i}", ['clip' => $this->clip("c{$i}.mp4")])->assertRedirect();
        }
        $video->refresh();
        $this->assertSame('manual', $video->video_clips['provider']);
        $this->assertSame($scenes, collect($video->video_clips['clips'])->where('status', 'done')->count());
        $this->assertSame($scenes, MediaAsset::withoutGlobalScopes()->where('kind', 'video')->count()); // clip cũng vào thư viện
        Storage::disk('public')->assertExists($video->video_clips['clips'][0]['path']);

        // không có ffmpeg: vẫn gửi duyệt, xem từng cảnh lần lượt, kèm ghi chú
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/clips-finish")->assertRedirect();
        $video->refresh();
        $this->assertSame('pending_approval', $video->status);
        $this->assertSame('manual', $video->video_provider);
        $this->assertFalse((bool) $video->video_is_mock);
        $this->assertStringContainsString('ffmpeg', $video->video_clips['merge_note']);
        $this->assertSame('pending', Approval::withoutGlobalScopes()->where('subject_id', $video->id)->value('status'));
        $this->actingAs($this->users['manager'])->get("/studio/{$video->id}")->assertOk()->assertSee('Phát lần lượt');
    }

    public function test_single_scene_uses_clip_directly_and_library_video_can_be_reused(): void
    {
        $video = $this->scriptOnlyVideo(10);
        $this->assertCount(1, $video->script['scenes']);

        $this->actingAs($this->users['marketer'])->post('/media', ['files' => [$this->clip('flow.mp4')]])->assertRedirect();
        $asset = MediaAsset::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/clips/1", ['media_id' => $asset->id])->assertRedirect();
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/clips-finish")->assertRedirect();

        $video->refresh();
        $this->assertSame('pending_approval', $video->status);
        $this->assertNotNull($video->video_url);
        $this->assertStringContainsString('scene-01-own.mp4', $video->video_url);
        $this->assertSame(1, MediaAsset::withoutGlobalScopes()->count()); // không nhân bản vào thư viện
    }

    public function test_rejects_wrong_files_bad_scene_and_other_org_media(): void
    {
        $video = $this->scriptOnlyVideo(10);
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/clips/1", ['clip' => UploadedFile::fake()->image('a.png')])->assertSessionHasErrors('clip');
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/clips/9", ['clip' => $this->clip()])->assertSessionHas('error');
        $this->actingAs($this->users['auditor'])->post("/studio/{$video->id}/clips/1", ['clip' => $this->clip()])->assertStatus(403);

        $other = \App\Models\Organization::create(['name' => 'Khác']);
        $foreign = MediaAsset::withoutGlobalScopes()->create([
            'organization_id' => $other->id, 'kind' => 'video', 'disk' => 'local', 'path' => 'x.mp4', 'original_name' => 'x.mp4', 'mime' => 'video/mp4', 'size' => 1,
        ]);
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/clips/1", ['media_id' => $foreign->id])->assertSessionHasErrors('media_id');
        $this->assertNull($video->fresh()->video_clips);
    }
}
