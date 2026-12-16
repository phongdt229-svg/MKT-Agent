<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiRun;
use App\Models\Task;
use App\Support\AgentPerformance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class AgentDashboardTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpOrganization();
    }

    private function agent(string $code): Agent
    {
        return Agent::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('code', $code)->first();
    }

    private function aiRun(Agent $agent, string $status, int $seconds, array $attrs = []): AiRun
    {
        $start = now()->subHours(2);

        $createdAt = $attrs['created_at'] ?? null;
        unset($attrs['created_at']);
        $run = AiRun::withoutGlobalScopes()->create($attrs + [
            'organization_id' => $this->org->id, 'type' => 'task_execution', 'agent_id' => $agent->id,
            'provider_id' => $this->mockProvider->id, 'model' => 'mock', 'status' => $status,
            'started_at' => $start, 'finished_at' => $start->copy()->addSeconds($seconds),
            'input_tokens' => 100, 'output_tokens' => 50, 'estimated_cost' => 0.01,
            'requested_by' => $this->users['manager']->id,
        ]);
        if ($createdAt) {
            $run->forceFill(['created_at' => $createdAt])->save();
        }

        return $run;
    }

    public function test_dashboard_shows_live_status_ranking_and_metrics(): void
    {
        $writer = $this->agent('content_writer');
        $seo = $this->agent('seo_specialist');
        $task = Task::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'title' => 'Viết bài Tết', 'status' => 'in_progress',
            'assignee_type' => 'agent', 'assignee_id' => $writer->id]);
        Task::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'title' => 'Bài cũ', 'status' => 'done',
            'assignee_type' => 'agent', 'assignee_id' => $writer->id, 'execution_status' => 'accepted']);
        foreach ([10, 20, 30] as $s) {
            $this->aiRun($writer, 'succeeded', $s);
        }
        $this->aiRun($writer, 'failed', 40, ['type' => 'task_revision', 'error_code' => 'provider_timeout', 'error_message' => 'Hết thời gian chờ']);
        $this->aiRun($seo, 'succeeded', 5);
        $this->aiRun($seo, 'running', 0, ['finished_at' => null, 'task_id' => null]);
        $this->aiRun($writer, 'succeeded', 9, ['created_at' => now()->subDays(20)]); // ngoài kỳ 7 ngày

        [$from, $to] = AgentPerformance::period('7d');
        $stats = AgentPerformance::forAgents(collect([$writer, $seo]), $from, $to);
        $w = $stats[$writer->id];
        $this->assertSame(4, $w['runs']);
        $this->assertSame(75.0, $w['success_rate']);
        $this->assertSame(25.0, $w['revision_rate']);
        $this->assertSame(25.0, $w['avg_seconds']);
        $this->assertSame(1, $w['tasks_open']);
        $this->assertSame(1, $w['tasks_done']);
        $this->assertSame(100.0, $w['acceptance_rate']);
        $this->assertSame(4, array_sum($w['series']));
        $this->assertCount(7, $w['series']);
        $this->assertSame(4, AgentPerformance::totals($stats)['outputs']); // Writer 3 + SEO 1 lần thành công trong kỳ

        $page = $this->actingAs($this->users['manager'])->get('/agents/dashboard')->assertOk();
        $page->assertSee('Đội ngũ Agent AI')->assertSee('Đang làm: Viết bài Tết')->assertSee('Đang lập kế hoạch')
            ->assertSee('Bảng xếp hạng hiệu suất')->assertSee('Hoạt động gần đây')->assertSee('75%');
        $this->get('/agents/dashboard?period=90d')->assertOk();
        $this->get('/agents/dashboard?period=<script>')->assertOk()->assertDontSee('<script>alert', false);

        $live = $this->getJson('/agents/dashboard/live')->assertOk();
        $this->assertSame('working', $live->json("agents.{$writer->id}.status"));
        $this->assertSame('thinking', $live->json("agents.{$seo->id}.status"));
        $this->assertSame(2, $live->json('busy'));

        // Văn phòng 3D dùng chung logic trạng thái
        $members = collect($this->getJson(route('office.state'))->json('members'))->keyBy('key');
        $this->assertSame('working', $members["agent-{$writer->id}"]['status']);
    }

    public function test_agent_detail_page_breaks_down_work(): void
    {
        $writer = $this->agent('content_writer');
        $this->aiRun($writer, 'succeeded', 12, ['type' => 'post_caption']);
        $this->aiRun($writer, 'failed', 3, ['error_code' => 'invalid_output', 'error_message' => 'AI trả về sai định dạng']);

        $this->actingAs($this->users['team_leader'])->get("/agents/{$writer->id}/performance?period=30d")->assertOk()
            ->assertSee($writer->name)->assertSee('Viết caption bài đăng')->assertSee('invalid_output')
            ->assertSee('AI trả về sai định dạng')->assertSee('15 lần chạy gần nhất')->assertSee('50%');
    }

    public function test_permissions_and_tenant_isolation(): void
    {
        $this->actingAs($this->users['marketer'])->get('/agents/dashboard')->assertForbidden();
        $this->actingAs($this->users['marketer'])->getJson('/agents/dashboard/live')->assertForbidden();

        $other = \App\Models\Organization::create(['name' => 'Khác']);
        $foreign = Agent::withoutGlobalScopes()->create(['organization_id' => $other->id, 'code' => 'x', 'name' => 'Agent lạ', 'role' => 'x', 'enabled' => true]);
        $this->actingAs($this->users['manager'])->get("/agents/{$foreign->id}/performance")->assertNotFound();
        $this->get('/agents/dashboard')->assertDontSee('Agent lạ');
    }
}
