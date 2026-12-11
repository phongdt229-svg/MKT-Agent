<?php

namespace Tests\Feature;

use App\Models\AiPlan;
use App\Support\UserGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class UserGuideTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
    }

    public function test_help_page_is_filtered_by_role(): void
    {
        $this->actingAs($this->users['marketer'])->get('/help')->assertOk()
            ->assertSee('Hướng dẫn sử dụng')
            ->assertSee('Sản xuất video &amp; đăng fanpage', false)
            ->assertSee('Lập kế hoạch với AI Manager')
            ->assertSee('Bài đăng ảnh / chữ / album')
            ->assertSee('Tự làm clip cho từng cảnh')
            ->assertSee('Thư viện file')
            ->assertDontSee('Token, chi phí &amp; ngân sách AI', false)
            ->assertDontSee('🛠️ Quản trị')
            ->assertSee('Câu hỏi thường gặp')
            ->assertSee('Nhân viên Marketing');

        $this->actingAs($this->users['auditor'])->get('/help')->assertOk()
            ->assertSee('Token, chi phí &amp; ngân sách AI', false)
            ->assertDontSee('Sản xuất video &amp; đăng fanpage', false)
            ->assertDontSee('Bài đăng ảnh / chữ / album');

        $this->actingAs($this->users['admin'])->get('/help')->assertOk()->assertSee('🛠️ Quản trị');
        $this->get('/')->assertOk()->assertSee('❓ Hướng dẫn');
    }

    public function test_new_user_gets_tour_once_and_can_replay_it(): void
    {
        $user = $this->users['marketer'];
        $this->actingAs($user)->get('/')->assertOk()->assertSee('id="tour"', false)->assertSee('data-act="skip"', false);
        // Không có bước dành cho quyền mình không có
        $this->assertNotContains('[data-tour=approvals]', array_column(UserGuide::tour($user), 'el'));

        $this->actingAs($user)->postJson('/onboarding/tour')->assertOk();
        $this->assertNotNull($user->fresh()->onboarding['tour_done_at']);
        $this->actingAs($user->fresh())->get('/')->assertOk()->assertDontSee('id="tour"', false);

        // Xem lại bằng ?tour=1; tour chỉ chạy ở Dashboard
        $this->actingAs($user->fresh())->get('/?tour=1')->assertOk()->assertSee('id="tour"', false);
        $this->actingAs($user->fresh())->get('/tasks?tour=1')->assertOk()->assertDontSee('id="tour"', false);
    }

    public function test_checklist_tracks_real_progress_and_can_be_hidden(): void
    {
        $user = $this->users['marketer'];
        $find = fn (string $key) => collect(UserGuide::checklist($user->fresh()))->firstWhere('key', $key);

        $keys = array_column(UserGuide::checklist($user), 'key');
        $this->assertContains('video', $keys);
        $this->assertNotContains('budget', $keys); // chỉ Admin
        $this->assertNotContains('approve', $keys);
        $this->assertFalse($find('calendar')['done']);
        $this->assertFalse($find('plan')['done']);

        $this->actingAs($user)->get('/')->assertSee('Bắt đầu nhanh');

        // Mở trang → tự đánh dấu
        $this->actingAs($user)->get('/calendar')->assertOk();
        $this->actingAs($user->fresh())->get('/help')->assertOk();
        $this->assertTrue($find('calendar')['done']);
        $this->assertTrue($find('help')['done']);

        // Làm việc thật → tự đánh dấu
        AiPlan::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Kế hoạch', 'input' => ['objective' => 'x'], 'status' => 'pending_approval', 'requested_by' => $user->id,
        ]);
        $this->actingAs($user->fresh());
        $this->assertTrue($find('plan')['done']);

        // Ẩn khỏi Dashboard rồi bật lại
        $this->actingAs($user->fresh())->post('/onboarding/checklist', ['show' => 0])->assertRedirect();
        $this->actingAs($user->fresh())->get('/')->assertOk()->assertDontSee('id="quickstart"', false);
        $this->actingAs($user->fresh())->post('/onboarding/checklist', ['show' => 1])->assertRedirect();
        $this->actingAs($user->fresh())->get('/')->assertOk()->assertSee('id="quickstart"', false);
    }

    public function test_guest_cannot_use_onboarding_endpoints(): void
    {
        $this->get('/help')->assertRedirect('/login');
        $this->post('/onboarding/tour')->assertRedirect('/login');
    }
}
