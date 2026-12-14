<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\BrandProduct;
use App\Models\BrandProfile;
use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\VideoProject;
use App\Services\Studio\ScriptPrompt;
use App\Support\BrandKit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class BrandKitTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        config(['studio.video.mock_render_seconds' => 0]);
        $this->setUpOrganization();
    }

    private function seedBrand(): void
    {
        $this->actingAs($this->users['manager'])->put('/brand', [
            'name' => 'ShopNhanh', 'voice' => 'Thân thiện, xưng mình – bạn',
            'banned_words' => "rẻ nhất\nmiễn phí trọn đời",
            'approved_claims' => "Hơn 5.000 shop đang dùng\nDùng thử 14 ngày",
            'hashtags' => "ShopNhanh\n#BanHang Nhe",
        ])->assertRedirect();
        $this->actingAs($this->users['manager'])->post('/brand/products', [
            'name' => 'Gói Cơ bản', 'price' => '199.000', 'price_note' => '/tháng', 'promo' => 'Giảm 20% tháng đầu',
            'promo_until' => now()->addDays(5)->toDateString(), 'is_active' => '1',
        ])->assertRedirect();
    }

    public function test_manager_edits_brand_and_others_can_only_view(): void
    {
        $this->seedBrand();
        $profile = BrandProfile::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(['rẻ nhất', 'miễn phí trọn đời'], $profile->banned_words);
        $this->assertSame(['#ShopNhanh', '#BanHangNhe'], $profile->hashtags);
        $product = BrandProduct::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(199000, $product->price);

        $this->actingAs($this->users['marketer'])->get('/brand')->assertOk()->assertSee('ShopNhanh')->assertSee('199.000đ /tháng');
        $this->actingAs($this->users['marketer'])->put('/brand', ['name' => 'Hack'])->assertForbidden();
        $this->actingAs($this->users['marketer'])->post('/brand/products', ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->users['reviewer'])->delete("/brand/products/{$product->id}")->assertForbidden();

        $this->actingAs($this->users['team_leader'])->put("/brand/products/{$product->id}", ['name' => 'Gói Cơ bản', 'price' => '249 000'])->assertRedirect();
        $product->refresh();
        $this->assertSame(249000, $product->price);
        $this->assertFalse($product->is_active);

        // Tổ chức khác không thấy / không sửa được
        $other = Organization::create(['name' => 'Org B']);
        $outsider = \App\Models\User::factory()->create(['organization_id' => $other->id, 'role' => 'admin']);
        $this->actingAs($outsider)->put("/brand/products/{$product->id}", ['name' => 'x'])->assertNotFound();
        $this->actingAs($outsider)->get('/brand')->assertOk()->assertDontSee('Gói Cơ bản');
    }

    public function test_context_includes_verified_data_and_drops_expired_promos(): void
    {
        $this->seedBrand();
        $ctx = BrandKit::context($this->org->id);
        $this->assertStringContainsString('ShopNhanh', $ctx);
        $this->assertStringContainsString('199.000đ /tháng', $ctx);
        $this->assertStringContainsString('Giảm 20% tháng đầu', $ctx);
        $this->assertStringContainsString('<brand_data>', $ctx);

        BrandProduct::withoutGlobalScopes()->update(['promo_until' => now()->subDays(2)->toDateString()]);
        $this->assertStringNotContainsString('Giảm 20%', BrandKit::context($this->org->id));

        // Tổ chức chưa khai báo → không thêm gì vào prompt
        $this->assertNull(BrandKit::context(Organization::create(['name' => 'Trống'])->id));

        // Được đưa vào prompt viết kịch bản
        $video = VideoProject::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'V', 'brief' => 'B', 'duration_seconds' => 60,
            'aspect_ratio' => '16:9', 'status' => 'draft', 'requested_by' => $this->users['marketer']->id,
        ]);
        $this->assertStringContainsString('HỒ SƠ THƯƠNG HIỆU', ScriptPrompt::prompt($video, null, null));
    }

    /** Hồ sơ thương hiệu chỉ là mặc định: video cho quán khác phải viết đúng quán đó (lỗi: brief cà phê nhưng AI viết ShopNhanh). */
    public function test_request_and_fanpage_outrank_default_brand_profile(): void
    {
        $this->seedBrand();
        $page = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'platform' => 'facebook', 'page_id' => 'cafe', 'name' => 'Cà phê Góc Phố (giả lập)',
            'mode' => 'mock', 'enabled' => true, 'created_by' => $this->users['admin']->id,
        ]);
        $video = VideoProject::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Cà phê sữa đá', 'brief' => 'Quảng cáo cà phê sữa đá', 'duration_seconds' => 10,
            'aspect_ratio' => '16:9', 'status' => 'draft', 'requested_by' => $this->users['marketer']->id, 'social_account_id' => $page->id,
        ]);
        $prompt = ScriptPrompt::prompt($video, null, null);

        $this->assertStringContainsString('Fanpage sẽ đăng: Cà phê Góc Phố', $prompt);
        $this->assertStringNotContainsString('(giả lập)', $prompt);
        $this->assertStringContainsString('thương hiệu MẶC ĐỊNH', $prompt);
        $this->assertStringContainsString('ĐÚNG sản phẩm / thương hiệu nêu trong tiêu đề và brief', $prompt);
    }

    public function test_check_flags_banned_words_unknown_prices_and_percents(): void
    {
        $this->seedBrand();
        $issues = BrandKit::check($this->org->id, 'ShopNhanh rẻ nhất! Chỉ 99k, gói cơ bản 199.000đ, giảm 20% và 90% khách hài lòng. Hơn 5.000 shop.');
        $messages = array_column($issues, 'message');
        $this->assertContains('error', array_column($issues, 'level'));
        $this->assertTrue(collect($messages)->contains(fn ($m) => str_contains($m, 'rẻ nhất')));
        $this->assertTrue(collect($messages)->contains(fn ($m) => str_contains($m, '99.000đ')));
        $this->assertFalse(collect($messages)->contains(fn ($m) => str_contains($m, '199.000đ')));
        $this->assertTrue(collect($messages)->contains(fn ($m) => str_contains($m, '90%')));
        $this->assertFalse(collect($messages)->contains(fn ($m) => str_contains($m, '20%')));
        $this->assertSame([], BrandKit::check($this->org->id, 'Gói cơ bản 199k/tháng, giảm 20% tháng đầu.'));

        // Từ cấm phải là nguyên từ: "rẻ nhất" không khớp trong "trẻ nhất"
        $this->assertSame([], BrandKit::check($this->org->id, 'Đội ngũ trẻ nhất.'));

        $this->actingAs($this->users['marketer'])->post('/brand/check', ['text' => 'Giá rẻ nhất thị trường'])
            ->assertRedirect();
        $this->actingAs($this->users['marketer'])->get('/brand')->assertOk();
        $this->actingAs($this->users['marketer'])->followingRedirects()->post('/brand/check', ['text' => 'Giá rẻ nhất thị trường'])
            ->assertSee('Dùng từ bị cấm');
    }

    public function test_reviewer_sees_brand_warnings_on_video(): void
    {
        foreach (['script_writer' => 'Biên kịch AI', 'video_producer' => 'Đạo diễn phim AI', 'fanpage_manager' => 'Quản lý Fanpage'] as $code => $name) {
            Agent::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'code' => $code, 'name' => $name, 'role' => $name,
                'provider_id' => $this->mockProvider->id, 'enabled' => true,
            ]);
        }
        $page = SocialAccount::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'FP', 'page_id' => 'd', 'mode' => 'mock', 'enabled' => true]);

        $this->actingAs($this->users['manager'])->put('/brand', ['name' => 'ShopNhanh', 'banned_words' => '#video'])->assertRedirect();
        $this->actingAs($this->users['marketer'])->post('/studio', [
            'title' => 'Ra mắt', 'brief' => 'Giới thiệu sản phẩm.', 'duration_seconds' => 60, 'social_account_id' => $page->id, 'auto_render' => '1',
        ])->assertRedirect();
        $video = VideoProject::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertContains('#video', $video->hashtags); // kịch bản mock luôn có hashtag này

        $this->actingAs($this->users['manager'])->get("/studio/{$video->id}")->assertOk()
            ->assertSee('Kiểm tra theo hồ sơ thương hiệu')->assertSee('Dùng từ bị cấm');
    }
}
