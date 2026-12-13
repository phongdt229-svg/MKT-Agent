<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiRun;
use App\Models\Approval;
use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Ai\ProviderException;
use App\Services\Studio\Publishing\FacebookPublisher;
use App\Services\Studio\ScriptNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class VideoStudioTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private SocialAccount $fanpage;

    protected function setUp(): void
    {
        parent::setUp();
        config(['studio.video.mock_render_seconds' => 0]);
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

    private function createVideo(array $overrides = []): VideoProject
    {
        $this->actingAs($this->users['marketer'])->post('/studio', $overrides + [
            'title' => 'Video ra mắt sản phẩm',
            'brief' => 'Giới thiệu công cụ quản lý bán hàng cho chủ shop online.',
            'duration_seconds' => 120,
            'social_account_id' => $this->fanpage->id,
            'auto_render' => '1',
        ])->assertRedirect();

        return VideoProject::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_full_pipeline_script_render_approve_publish(): void
    {
        $video = $this->createVideo();

        // 1. Kịch bản: ngang 16:9, 2 phút, có caption + hashtag
        $this->assertSame('16:9', $video->aspect_ratio);
        $this->assertSame(120, $video->duration_seconds);
        $this->assertSame(120, ScriptNormalizer::totalDuration($video->script));
        $this->assertNotEmpty($video->caption);
        $this->assertContains('#video', $video->hashtags);
        $this->assertStringContainsString('16:9', $video->script['scenes'][0]['video_prompt']);
        $this->assertSame(1, $video->script_version);
        $this->assertSame('succeeded', AiRun::withoutGlobalScopes()->where('video_project_id', $video->id)->first()->status);

        // 2. Phim (mock) → tự gửi duyệt, chưa đăng gì
        $this->assertSame('pending_approval', $video->status);
        $this->assertTrue($video->video_is_mock);
        $this->assertNull($video->post_id);
        $approval = Approval::withoutGlobalScopes()->where('subject_type', 'video_project')->firstOrFail();
        $this->assertSame('pending', $approval->status);

        // Người tạo không được tự duyệt
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/decision", ['action' => 'approve'])->assertStatus(403);
        $this->assertNull($video->fresh()->post_id);

        // 3+4. Manager duyệt → đăng fanpage
        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/decision", ['action' => 'approve'])->assertRedirect();
        $video->refresh();
        $this->assertSame('published', $video->status);
        $this->assertStringStartsWith('mock_', $video->post_id);
        $this->assertNotNull($video->published_at);
        $this->assertSame('approved', $approval->fresh()->status);

        $this->actingAs($this->users['manager'])->get("/studio/{$video->id}")->assertOk()->assertSee('Đã đăng lên fanpage');
    }

    public function test_request_changes_then_ai_rewrite_resubmits_same_approval(): void
    {
        $video = $this->createVideo();
        $this->actingAs($this->users['reviewer'])->post("/studio/{$video->id}/decision", ['action' => 'request_changes', 'comment' => 'Hook mạnh hơn'])->assertRedirect();
        $this->assertSame('changes_requested', $video->fresh()->status);

        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/rewrite", ['feedback' => 'Hook mạnh hơn'])->assertRedirect();
        $video->refresh();
        $this->assertSame(2, $video->script_version);
        $this->assertStringContainsString('bản chỉnh sửa', $video->script['title']);
        $this->assertSame('pending_approval', $video->status);

        $this->assertSame(1, Approval::withoutGlobalScopes()->count());
        $approval = Approval::withoutGlobalScopes()->first();
        $this->assertSame('pending', $approval->status);
        $this->assertSame(2, $approval->subject_version);
    }

    public function test_editing_caption_keeps_video_but_editing_scenes_requires_rerender(): void
    {
        $video = $this->createVideo();
        $scenes = $video->script['scenes'];

        $this->actingAs($this->users['marketer'])->put("/studio/{$video->id}", [
            'caption' => 'Caption mới', 'hashtags' => 'video, shop', 'scenes' => $scenes,
        ])->assertRedirect();
        $video->refresh();
        $this->assertSame('pending_approval', $video->status);
        $this->assertTrue($video->hasVideo());
        $this->assertSame(['#video', '#shop'], $video->hashtags);

        $scenes[0]['voiceover'] = 'Lời thoại mới';
        $this->actingAs($this->users['marketer'])->put("/studio/{$video->id}", [
            'caption' => 'Caption mới', 'scenes' => $scenes,
        ])->assertRedirect();
        $video->refresh();
        $this->assertSame('changes_requested', $video->status);
        $this->assertFalse($video->hasVideo());
        $this->assertSame('changes_requested', $video->latestApproval()->status);

        // Không duyệt được khi chưa có phim mới
        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/decision", ['action' => 'approve'])->assertSessionHas('error');
        $this->assertNull($video->fresh()->post_id);

        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/render")->assertRedirect();
        $this->assertSame('pending_approval', $video->fresh()->status);
        $this->assertSame('pending', $video->latestApproval()->status);
    }

    public function test_cannot_approve_mock_video_to_live_fanpage(): void
    {
        $live = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage thật', 'page_id' => '12345', 'mode' => 'live',
            'access_token' => 'EAAB-secret-token-9999', 'enabled' => true,
        ]);
        $video = $this->createVideo(['social_account_id' => $live->id]);

        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/decision", ['action' => 'approve'])->assertSessionHas('error');
        $video->refresh();
        $this->assertSame('pending_approval', $video->status);
        $this->assertSame('pending', $video->latestApproval()->status);
    }

    public function test_facebook_publisher_posts_real_video_without_leaking_token(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '987654'])]);
        $live = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage thật', 'page_id' => '12345', 'mode' => 'live',
            'access_token' => 'EAAB-secret-token-9999', 'enabled' => true,
        ]);
        $video = VideoProject::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'T', 'brief' => 'B', 'status' => 'publishing',
            'script' => ['title' => 'Tiêu đề'], 'caption' => 'Xin chào', 'hashtags' => ['#a'],
            'video_url' => 'https://cdn.example.com/v.mp4', 'video_is_mock' => false, 'social_account_id' => $live->id,
        ]);

        $result = app(FacebookPublisher::class)->publish($live, $video);

        $this->assertSame('987654', $result->postId);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/12345/videos')
            && $req['file_url'] === 'https://cdn.example.com/v.mp4'
            && $req['description'] === "Xin chào\n\n#a"
            && $req->hasHeader('Authorization', 'Bearer EAAB-secret-token-9999')
            && ! str_contains($req->url(), 'secret'));
        $this->assertStringNotContainsString('secret', SocialAccount::withoutGlobalScopes()->find($live->id)->toJson());
    }

    public function test_facebook_errors_are_normalized(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 400)]);
        $live = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'P', 'page_id' => '1', 'mode' => 'live', 'access_token' => 'bad', 'enabled' => true,
        ]);

        try {
            app(FacebookPublisher::class)->healthCheck($live);
            $this->fail('Expected exception');
        } catch (ProviderException $e) {
            $this->assertSame('AUTHENTICATION_FAILED', $e->errorCode);
        }
    }

    public function test_permissions_and_tenant_isolation(): void
    {
        $video = $this->createVideo();

        $this->actingAs($this->users['auditor'])->post('/studio', ['title' => 'x', 'brief' => 'y', 'duration_seconds' => 120])->assertStatus(403);
        $this->actingAs($this->users['auditor'])->get("/studio/{$video->id}")->assertOk();
        $this->actingAs($this->users['marketer'])->get('/fanpages/create')->assertStatus(403);

        $other = Organization::create(['name' => 'Khác']);
        $outsider = User::factory()->create(['organization_id' => $other->id, 'role' => 'admin']);
        $this->actingAs($outsider)->get("/studio/{$video->id}")->assertNotFound();
    }

    public function test_fanpage_token_is_encrypted_and_kept_when_blank(): void
    {
        $this->actingAs($this->users['admin'])->post('/fanpages', [
            'name' => 'Page thật', 'page_id' => '555', 'mode' => 'live', 'access_token' => 'EAAB-token-abcd', 'enabled' => '1',
        ])->assertRedirect('/fanpages');
        $page = SocialAccount::withoutGlobalScopes()->where('page_id', '555')->firstOrFail();
        $this->assertSame('abcd', $page->token_last4);
        $this->assertNotSame('EAAB-token-abcd', $page->getRawOriginal('access_token'));

        $this->actingAs($this->users['admin'])->put("/fanpages/{$page->id}", [
            'name' => 'Page đổi tên', 'page_id' => '555', 'mode' => 'live', 'access_token' => '', 'enabled' => '1',
        ])->assertRedirect('/fanpages');
        $this->assertSame('EAAB-token-abcd', $page->fresh()->access_token);

        $this->actingAs($this->users['admin'])->get('/fanpages')->assertOk()->assertDontSee('EAAB-token-abcd');
    }

    public function test_script_is_fitted_to_chosen_duration(): void
    {
        // Mock viết kịch bản 120s; chọn 30s thì chỉ giữ 3 cảnh (cảnh đầu + cảnh kết) tổng đúng 30s
        $video = $this->createVideo(['duration_seconds' => 30, 'auto_render' => '0']);
        $this->assertSame(30, ScriptNormalizer::totalDuration($video->script));
        $this->assertCount(3, $video->script['scenes']);
        $this->assertStringContainsString('Free trial', $video->script['scenes'][2]['video_prompt']); // giữ cảnh kêu gọi hành động

        $fitted = ScriptNormalizer::fitDuration(['scenes' => [['duration_seconds' => 10], ['duration_seconds' => 12]]], 30);
        $this->assertSame([10, 12], array_column($fitted['scenes'], 'duration_seconds')); // viết thiếu: giữ nguyên
    }

    public function test_pages_render(): void
    {
        $video = $this->createVideo();
        foreach (['/studio', "/studio/{$video->id}", "/studio/{$video->id}/edit", '/fanpages', '/approvals', '/ai/runs', '/office/state'] as $url) {
            $this->actingAs($this->users['manager'])->get($url)->assertOk();
        }
    }
}
