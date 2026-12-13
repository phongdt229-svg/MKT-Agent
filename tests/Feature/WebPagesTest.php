<?php

namespace Tests\Feature;

use App\Models\AiPlan;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

/** Smoke test: mọi màn hình chính render được với dữ liệu thật. */
class WebPagesTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Đăng nhập');
    }

    public function test_login_with_valid_credentials(): void
    {
        $this->post('/login', ['email' => $this->users['manager']->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->users['manager']);
    }

    public function test_full_flow_through_web_ui(): void
    {
        $campaign = $this->campaign();

        // Marketer gửi yêu cầu lập kế hoạch
        $this->actingAs($this->users['marketer'])
            ->post(route('ai.plans.store'), ['objective' => 'Tăng lượt đăng ký dùng thử 20%', 'campaign_id' => $campaign->id, 'channels' => 'website, email'])
            ->assertRedirect();
        $plan = AiPlan::withoutGlobalScopes()->first();
        $this->get(route('ai.plans.show', $plan))->assertOk()->assertSee('đề xuất của AI', false)->assertSee('không thể tự phê duyệt');

        // Reviewer phê duyệt
        $this->actingAs($this->users['reviewer'])->get(route('approvals.index'))->assertOk()->assertSee($plan->title);
        $this->post(route('ai.plans.decide', $plan), ['action' => 'approve'])->assertRedirect(route('ai.plans.show', $plan));
        $this->assertSame(3, Task::withoutGlobalScopes()->count());

        // Manager xem các màn hình
        $this->actingAs($this->users['admin']);
        $task = Task::withoutGlobalScopes()->first();
        foreach ([
            route('dashboard'), route('campaigns.index'), route('campaigns.show', $campaign), route('campaigns.create'),
            route('tasks.index'), route('tasks.board'), route('tasks.show', $task), route('tasks.edit', $task), route('tasks.create'),
            route('ai.index'), route('ai.plans.show', $plan), route('ai.runs.index'), route('ai.runs.show', $plan->runs()->first()),
            route('agents.index'), route('agents.create'), route('providers.index'), route('providers.create'),
            route('providers.edit', $this->mockProvider), route('admin.users'), route('admin.audit'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_office_state_reflects_real_work(): void
    {
        $writer = \App\Models\Agent::withoutGlobalScopes()->where('code', 'content_writer')->first();
        \App\Models\Agent::withoutGlobalScopes()->where('code', 'seo_specialist')->update(['enabled' => false]);
        Task::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Viết bài blog', 'status' => 'in_progress',
            'assignee_type' => 'agent', 'assignee_id' => $writer->id,
        ]);
        Task::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Chờ brief', 'status' => 'blocked', 'blocked_reason' => 'x',
            'assignee_type' => 'user', 'assignee_id' => $this->users['marketer']->id,
        ]);

        $this->actingAs($this->users['manager'])->get(route('office'))->assertOk()->assertSee('office.js');
        // Giao diện theo ngày lễ / mùa: tự động + xem thử, tham số lạ bị bỏ qua
        $this->get(route('office'))->assertSee('data-theme=', false)->assertSee('Tự động theo ngày');
        $this->get(route('office'))->assertSee('Phòng họp')->assertSee('Phòng ăn')->assertSee('Gym')->assertSee('Phòng chiếu phim');
        foreach (['office.js', 'office-person.js', 'office-season.js', 'office-amenities.js'] as $js) {
            $this->assertFileExists(public_path('js/'.$js));
        }
        $this->get(route('office', ['theme' => 'tet']))->assertOk()->assertSee('Đang xem thử: Tết Nguyên Đán');
        $this->get(route('office', ['theme' => '<b>x</b>']))->assertOk()->assertDontSee('<b>x</b>', false)->assertDontSee('Đang xem thử');
        $members = collect($this->getJson(route('office.state'))->assertOk()->json('members'))->keyBy('key');

        $this->assertSame('working', $members["agent-{$writer->id}"]['status']);
        $this->assertSame('Đang làm: Viết bài blog', $members["agent-{$writer->id}"]['activity']);
        $this->assertSame('offline', $members->firstWhere('name', 'SEO')['status']);
        $this->assertSame('blocked', $members["user-{$this->users['marketer']->id}"]['status']);
        $this->assertTrue($members->firstWhere('name', 'AI Manager')['is_manager']);
    }

    public function test_web_transition_error_is_shown_as_flash(): void
    {
        $task = Task::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'T', 'status' => 'todo', 'created_by' => $this->users['manager']->id,
        ]);
        $this->actingAs($this->users['manager'])->from(route('tasks.show', $task))
            ->post(route('tasks.transition', $task), ['status' => 'blocked'])
            ->assertRedirect(route('tasks.show', $task))
            ->assertSessionHas('error');
    }

    public function test_marketer_cannot_open_admin_pages(): void
    {
        $this->actingAs($this->users['marketer']);
        $this->get(route('admin.users'))->assertForbidden();
        $this->get(route('providers.index'))->assertForbidden();
        $this->get(route('campaigns.create'))->assertForbidden();
    }
}
