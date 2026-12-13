<?php

namespace Tests\Feature;

use App\Models\AiRun;
use App\Models\Approval;
use App\Models\MediaAsset;
use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\Studio\Publishing\FacebookPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

/** Bài đăng chữ / 1 ảnh / album: AI viết caption (Mock) → duyệt → đăng. Không gọi API thật. */
class SocialPostTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private SocialAccount $fanpage;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        config(['media.disk' => 'local']);
        $this->setUpOrganization();
        $this->fanpage = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage Test', 'page_id' => 'demo', 'mode' => 'mock', 'enabled' => true,
        ]);
    }

    private function images(int $n): array
    {
        $files = [];
        for ($i = 1; $i <= $n; $i++) {
            $files[] = UploadedFile::fake()->image("anh-{$i}.jpg", 800, 600);
        }
        $this->actingAs($this->users['marketer'])->from('/media')->post('/media', ['files' => $files])->assertRedirect();

        return MediaAsset::withoutGlobalScopes()->orderBy('id')->pluck('id')->all();
    }

    private function createPost(array $data): SocialPost
    {
        $this->actingAs($this->users['marketer'])->post('/posts', $data + [
            'title' => 'Bài thử nghiệm Q7-XYZ', 'type' => 'text', 'social_account_id' => $this->fanpage->id,
        ])->assertRedirect();

        return SocialPost::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_ai_captions_then_approve_and_publish_photo_post(): void
    {
        $post = $this->createPost([
            'type' => 'photo', 'brief' => 'Giảm 20% tuần đầu khai trương.', 'ask_ai' => '1',
            'photos' => [UploadedFile::fake()->image('mat-tien.jpg', 1200, 900)],
        ]);

        // AI (Mock) viết 3 phiên bản, bài trống được điền sẵn phiên bản 1
        $this->assertCount(3, $post->variants);
        $this->assertNull($post->ai_status);
        $this->assertSame($post->variants[0]['message'], $post->message);
        $this->assertCount(1, $post->photos());
        $this->assertSame('mat-tien.jpg', $post->photos()->first()->original_name);
        $run = AiRun::withoutGlobalScopes()->where('social_post_id', $post->id)->firstOrFail();
        $this->assertSame(['post_caption', 'succeeded'], [$run->type, $run->status]);

        // chọn phiên bản 2
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/variant", ['index' => 1])->assertRedirect();
        $this->assertSame($post->variants[1]['message'], $post->fresh()->message);

        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit")->assertRedirect();
        $post->refresh();
        $this->assertSame('pending_approval', $post->status);
        $approval = Approval::withoutGlobalScopes()->where('subject_type', 'social_post')->firstOrFail();

        // người tạo không được tự duyệt
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/decision", ['action' => 'approve']);
        $this->assertSame('pending_approval', $post->fresh()->status);
        $this->assertNull($post->fresh()->post_id);

        $this->actingAs($this->users['manager'])->post("/posts/{$post->id}/decision", ['action' => 'approve'])->assertRedirect();
        $post->refresh();
        $this->assertSame('published', $post->status);
        $this->assertStringStartsWith('mock_', $post->post_id);
        $this->assertSame('approved', $approval->fresh()->status);

        $this->actingAs($this->users['manager'])->get("/posts/{$post->id}")->assertOk()->assertSee('Đã đăng lên fanpage');
        $this->actingAs($this->users['manager'])->get('/approvals?status=all')->assertOk()->assertSee('Bài thử nghiệm Q7-XYZ');
    }

    public function test_photo_count_rules_and_edit_while_pending_returns_to_draft(): void
    {
        $ids = $this->images(3);
        $post = $this->createPost(['type' => 'photo', 'message' => 'Chào mừng!', 'media_ids' => [$ids[0], $ids[1]]]);
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit")->assertSessionHas('error');
        $this->assertSame('draft', $post->fresh()->status);

        $this->actingAs($this->users['marketer'])->put("/posts/{$post->id}", ['type' => 'album', 'photos_submitted' => '1', 'media_ids' => $ids])->assertRedirect();
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit")->assertRedirect();
        $this->assertSame('pending_approval', $post->fresh()->status);
        $this->assertSame($ids, $post->fresh()->photos()->pluck('id')->all());

        // sửa caption khi đang chờ duyệt → rút về nháp, tăng phiên bản
        $this->actingAs($this->users['marketer'])->put("/posts/{$post->id}", ['message' => 'Chào mừng bạn!', 'hashtags' => '#q7 khaitruong'])->assertRedirect();
        $post->refresh();
        $this->assertSame('draft', $post->status);
        $this->assertSame(['#q7', '#khaitruong'], $post->hashtags);
        $this->assertGreaterThan(1, $post->version);
        $this->assertSame('changes_requested', Approval::withoutGlobalScopes()->first()->status);
        $this->assertCount(3, $post->photos()); // không gửi media_ids → giữ nguyên ảnh

        // gửi lại dùng lại phiếu duyệt cũ với phiên bản mới
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit")->assertRedirect();
        $this->assertSame(1, Approval::withoutGlobalScopes()->count());
        $this->assertSame($post->version, Approval::withoutGlobalScopes()->first()->subject_version);
    }

    public function test_schedule_then_publish_due_by_scheduler(): void
    {
        $at = now('Asia/Ho_Chi_Minh')->addHours(2)->format('Y-m-d\TH:i');
        $post = $this->createPost(['message' => 'Hẹn giờ đăng', 'scheduled_at' => $at]);
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit");
        $this->actingAs($this->users['manager'])->post("/posts/{$post->id}/decision", ['action' => 'approve'])->assertRedirect();
        $this->assertSame('scheduled', $post->fresh()->status);

        $this->artisan('studio:publish-scheduled')->assertSuccessful();
        $this->assertSame('scheduled', $post->fresh()->status);

        $this->travel(3)->hours();
        $this->artisan('studio:publish-scheduled')->assertSuccessful();
        $this->assertSame('published', $post->fresh()->status);

        $this->actingAs($this->users['manager'])->get('/calendar')->assertOk()->assertSee('Bài thử nghiệm Q7-XYZ');
    }

    public function test_reject_and_request_changes(): void
    {
        $post = $this->createPost(['message' => 'Nội dung 1']);
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit");
        $this->actingAs($this->users['reviewer'])->post("/posts/{$post->id}/decision", ['action' => 'request_changes'])->assertSessionHas('error'); // thiếu lý do
        $this->actingAs($this->users['reviewer'])->post("/posts/{$post->id}/decision", ['action' => 'request_changes', 'comment' => 'Thêm địa chỉ'])->assertRedirect();
        $this->assertSame('changes_requested', $post->fresh()->status);

        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit");
        $this->actingAs($this->users['reviewer'])->post("/posts/{$post->id}/decision", ['action' => 'reject', 'comment' => 'Không phù hợp'])->assertRedirect();
        $this->assertSame('rejected', $post->fresh()->status);
        $this->assertNull($post->fresh()->post_id);
    }

    public function test_facebook_text_photo_and_album_requests(): void
    {
        $live = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage thật', 'page_id' => '12345', 'mode' => 'live',
            'access_token' => 'EAAB-secret-token-9999', 'enabled' => true,
        ]);
        $ids = $this->images(3);
        Http::fake([
            'graph.facebook.com/*/12345/feed' => Http::response(['id' => '12345_777']),
            'graph.facebook.com/*/12345/photos' => Http::sequence()
                ->push(['id' => 'p1', 'post_id' => '12345_111'])
                ->push(['id' => 'm1'])->push(['id' => 'm2'])->push(['id' => 'm3']),
        ]);
        $fb = app(FacebookPublisher::class);
        $make = fn (string $type, array $media) => SocialPost::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'created_by' => $this->users['marketer']->id, 'title' => $type, 'type' => $type,
            'message' => 'Xin chào', 'hashtags' => ['#a'], 'media_ids' => $media, 'social_account_id' => $live->id,
        ]);

        $this->assertSame('12345_777', $fb->publishPost($live, $make('text', []))->postId);
        $photo = $fb->publishPost($live, $make('photo', [$ids[0]]));
        $this->assertSame('12345_111', $photo->postId);
        $this->assertSame('12345_777', $fb->publishPost($live, $make('album', $ids))->postId);

        $recorded = collect(Http::recorded())->map(fn ($pair) => $pair[0]);
        $this->assertCount(6, $recorded); // feed, photo, 3 ảnh album, feed
        $this->assertSame("Xin chào\n\n#a", $recorded[0]['message']);
        $album = $recorded->last();
        $this->assertStringEndsWith('/12345/feed', $album->url());
        $this->assertSame('{"media_fbid":"m1"}', $album['attached_media[0]']);
        $this->assertSame('{"media_fbid":"m3"}', $album['attached_media[2]']);
        $recorded->each(function (HttpRequest $r) {
            $this->assertSame('Bearer EAAB-secret-token-9999', $r->header('Authorization')[0]);
            $this->assertStringNotContainsString('EAAB-secret', $r->url()); // token không nằm trên URL
        });
    }

    public function test_publish_failure_is_reported_and_can_retry(): void
    {
        $live = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage thật', 'page_id' => '12345', 'mode' => 'live',
            'access_token' => 'EAAB-secret-token-9999', 'enabled' => true,
        ]);
        Http::fake(['graph.facebook.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Temporary error', 'code' => 2]], 500)
            ->push(['id' => '12345_9'])]);
        $post = $this->createPost(['message' => 'Bài thật', 'social_account_id' => $live->id]);
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit");
        $this->actingAs($this->users['manager'])->post("/posts/{$post->id}/decision", ['action' => 'approve']);
        $post->refresh();
        $this->assertSame('publish_failed', $post->status);
        $this->assertStringNotContainsString('EAAB', (string) $post->last_error);

        $this->actingAs($this->users['manager'])->post("/posts/{$post->id}/retry-publish")->assertRedirect();
        $this->assertSame(['published', '12345_9'], [$post->fresh()->status, $post->fresh()->post_id]);
    }

    public function test_permissions_and_tenant_isolation(): void
    {
        $post = $this->createPost(['message' => 'Riêng tư']);
        $this->actingAs($this->users['auditor'])->get("/posts/{$post->id}")->assertOk();
        $this->actingAs($this->users['auditor'])->post('/posts', ['title' => 'x', 'type' => 'text'])->assertStatus(403);
        $this->actingAs($this->users['auditor'])->post("/posts/{$post->id}/captions")->assertStatus(403);

        $other = Organization::create(['name' => 'Khác']);
        $outsider = User::factory()->create(['organization_id' => $other->id, 'role' => 'admin']);
        $this->actingAs($outsider)->get("/posts/{$post->id}")->assertNotFound();
        $this->actingAs($outsider)->get('/posts')->assertOk()->assertDontSee('Bài thử nghiệm Q7-XYZ');

        // không dùng được ảnh của tổ chức khác
        $foreign = MediaAsset::withoutGlobalScopes()->create([
            'organization_id' => $other->id, 'kind' => 'image', 'disk' => 'local', 'path' => 'x.jpg', 'original_name' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => 1,
        ]);
        $this->actingAs($this->users['marketer'])->put("/posts/{$post->id}", ['media_ids' => [$foreign->id]])->assertSessionHasErrors('media_ids.0');

        // xóa bài nháp
        $this->actingAs($this->users['marketer'])->delete("/posts/{$post->id}")->assertRedirect('/posts');
        $this->assertNull(SocialPost::withoutGlobalScopes()->find($post->id));
    }

    public function test_metrics_recorded_synced_and_counted_in_campaign_kpi(): void
    {
        $campaign = $this->campaign();
        \App\Models\CampaignKpi::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'campaign_id' => $campaign->id, 'metric' => 'views', 'target' => 100,
        ]);
        $post = $this->createPost(['message' => 'Có số liệu', 'campaign_id' => $campaign->id]);
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit");
        $this->actingAs($this->users['manager'])->post("/posts/{$post->id}/decision", ['action' => 'approve']);
        $post->refresh();

        // mốc ban đầu ngay khi đăng
        $this->assertSame('published', $post->status);
        $this->assertSame('mock', $post->metrics['source']);
        $this->assertSame(0, $post->metrics['views']);
        $this->assertNull($post->metrics['avg_watch_seconds']); // bài ảnh/chữ không có thời gian xem
        $this->assertSame(1, \App\Models\PostMetric::withoutGlobalScopes()->where('social_post_id', $post->id)->count());

        $this->travel(2)->days();
        $this->artisan('metrics:sync')->assertSuccessful();
        $post->refresh();
        $this->assertGreaterThan(100, $post->metrics['views']);
        $this->assertSame(2, \App\Models\PostMetric::withoutGlobalScopes()->where('social_post_id', $post->id)->count());

        $perf = \App\Services\Marketing\CampaignPerformance::build($campaign->fresh());
        $this->assertSame(1, $perf['totals']['posts']);
        $this->assertSame($post->metrics['views'], $perf['totals']['views']);
        $this->assertSame('achieved', $perf['kpis'][0]['status']);

        $this->actingAs($this->users['manager'])->get("/posts/{$post->id}")->assertOk()->assertSee('Hiệu quả bài đăng')->assertSee('Lượt hiển thị');
        $this->actingAs($this->users['manager'])->get('/reports/performance?kind=post')->assertOk()->assertSee('Bài thử nghiệm Q7-XYZ');
        $this->actingAs($this->users['manager'])->get('/reports/performance?kind=video')->assertOk()->assertDontSee('Bài thử nghiệm Q7-XYZ');

        $this->travel(1)->hours();
        $this->actingAs($this->users['manager'])->post("/posts/{$post->id}/metrics")->assertRedirect()->assertSessionHas('success');
        $this->assertSame(3, \App\Models\PostMetric::withoutGlobalScopes()->where('social_post_id', $post->id)->count());
    }

    public function test_facebook_post_metrics_parsed_and_missing_insights_is_partial(): void
    {
        $live = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage thật', 'page_id' => '12345', 'mode' => 'live',
            'access_token' => 'EAAB-secret-token-9999', 'enabled' => true,
        ]);
        $post = SocialPost::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'created_by' => $this->users['marketer']->id, 'title' => 'FB', 'type' => 'text',
            'message' => 'x', 'social_account_id' => $live->id, 'status' => 'published', 'post_id' => '12345_777', 'published_at' => now(),
        ]);
        Http::fake([
            'graph.facebook.com/*/12345_777/insights*' => Http::sequence()
                ->push(['data' => [
                    ['name' => 'post_impressions', 'values' => [['value' => 900]]],
                    ['name' => 'post_impressions_unique', 'values' => [['value' => 600]]],
                    ['name' => 'post_clicks', 'values' => [['value' => 42]]],
                ]])
                ->push(['error' => ['message' => 'Requires read_insights', 'code' => 10]], 403),
            'graph.facebook.com/*/12345_777?*' => Http::sequence()
                ->push(['reactions' => ['summary' => ['total_count' => 31]], 'comments' => ['summary' => ['total_count' => 5]], 'shares' => ['count' => 3]])
                ->push(['reactions' => ['summary' => ['total_count' => 40]], 'comments' => ['summary' => ['total_count' => 0]]]),
        ]);
        $data = app(\App\Services\Marketing\PostMetricsService::class)->sync($post);
        $this->assertSame([900, 600, 900, 31, 5, 3, 42], [$data['views'], $data['reach'], $data['impressions'], $data['reactions'], $data['comments'], $data['shares'], $data['clicks']]);
        $this->assertSame('facebook', $post->fresh()->metrics['source']);
        $this->assertNull($post->fresh()->metrics_error);

        // thiếu quyền insights: vẫn lưu tương tác, kèm cảnh báo, không lộ token
        $data = app(\App\Services\Marketing\PostMetricsService::class)->sync($post->fresh());
        $this->assertSame(40, $data['reactions']);
        $this->assertStringContainsString('read_insights', $post->fresh()->metrics_error);
        $this->assertStringNotContainsString('EAAB', (string) $post->fresh()->metrics_error);
    }

    public function test_pages_render(): void
    {
        $this->images(2);
        $post = $this->createPost(['message' => 'Xem trước']);
        $this->actingAs($this->users['marketer'])->get('/posts')->assertOk()->assertSee('Tạo bài mới')->assertSee('anh-1.jpg', false);
        $this->actingAs($this->users['marketer'])->get("/posts/{$post->id}")->assertOk()->assertSee('Gợi ý caption của AI')->assertSee('Gửi duyệt');
        $this->actingAs($this->users['marketer'])->get('/posts/create')->assertRedirect();
    }
}
