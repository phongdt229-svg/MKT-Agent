<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Marketing\ContentInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class ManualPublishTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    public function test_approved_post_waits_for_manual_publishing(): void
    {
        Http::preventStrayRequests();
        $this->setUpOrganization();
        $page = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Trang đăng tay', 'page_id' => '123', 'mode' => 'manual', 'enabled' => true,
        ]);
        $this->actingAs($this->users['marketer'])->post('/posts', [
            'title' => 'Cứu hộ 24/7', 'type' => 'text', 'message' => 'Gọi là có.', 'social_account_id' => $page->id,
        ])->assertRedirect();
        $post = SocialPost::withoutGlobalScopes()->latest('id')->firstOrFail();

        // chưa duyệt thì không đánh dấu đã đăng được
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/mark-published");
        $this->assertSame('draft', $post->fresh()->status);

        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/submit")->assertRedirect();
        $this->actingAs($this->users['manager'])->post("/posts/{$post->id}/decision", ['action' => 'approve'])->assertRedirect();
        $this->assertSame('awaiting_manual', $post->fresh()->status);
        $this->actingAs($this->users['marketer'])->get("/posts/{$post->id}")->assertOk()->assertSee('Đăng tay lên fanpage');

        $url = 'https://www.facebook.com/123/posts/456';
        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/mark-published", ['post_url' => $url])->assertRedirect();
        $post->refresh();
        $this->assertSame(['published', $url, null], [$post->status, $post->post_url, $post->post_id]);
        $this->assertNotNull($post->published_at);

        $this->actingAs($this->users['marketer'])->post("/posts/{$post->id}/manual-metrics", ['reach' => 200, 'reactions' => 10])->assertRedirect();
        $this->assertSame([200, 10, 'manual'], [$post->fresh()->metrics['reach'], $post->fresh()->metrics['reactions'], $post->fresh()->metrics['source']]);
        $this->actingAs($this->users['marketer'])->get("/posts/{$post->id}")->assertOk()->assertSee('nhập tay');
    }

    public function test_insights_need_enough_posts_in_two_groups(): void
    {
        $row = fn (string $kind, int $engagements) => [
            'video' => (object) ['published_at' => now()], 'kind' => $kind, 'reach' => 100, 'engagements' => $engagements,
        ];
        $video = collect([$row('Video', 10), $row('Video', 10), $row('Video', 10)]);

        $this->assertSame([], ContentInsights::build($video));

        $insights = ContentInsights::build($video->concat([$row('Ảnh', 2), $row('Ảnh', 2), $row('Ảnh', 2)]));
        $this->assertSame(['Loại bài', 'Video', 'Ảnh'], [$insights[0]['title'], $insights[0]['best'], $insights[0]['worst']]);
    }
}
