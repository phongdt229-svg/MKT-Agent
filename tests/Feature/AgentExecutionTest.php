<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiPlan;
use App\Models\AiRun;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class AgentExecutionTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
    }

    private function agentTask(string $code = 'content_writer', array $attrs = []): Task
    {
        $agent = Agent::withoutGlobalScopes()->where('code', $code)->firstOrFail();

        return Task::withoutGlobalScopes()->create($attrs + [
            'organization_id' => $this->org->id, 'title' => 'Soạn bài blog "Mẹo bán hàng Tết"',
            'description' => 'Bài 800 chữ cho chủ shop online.', 'status' => 'todo', 'priority' => 'normal',
            'assignee_type' => 'agent', 'assignee_id' => $agent->id, 'created_by' => $this->users['manager']->id,
        ]);
    }

    public function test_agent_executes_task_then_manager_accepts(): void
    {
        $task = $this->agentTask();

        $this->actingAs($this->users['manager'])->post(route('tasks.execute', $task))
            ->assertRedirect(route('tasks.show', $task))->assertSessionHas('success');

        $task->refresh();
        $this->assertSame('review', $task->status);
        $this->assertSame('awaiting_review', $task->execution_status);
        $this->assertSame(1, $task->deliverable_version);

        $v1 = $task->latestDeliverable();
        $this->assertSame('ai', $v1->source);
        $this->assertNotEmpty($v1->content);
        // Mock lấy đúng tiêu đề nhiệm vụ (có dấu ngoặc kép) từ prompt
        $this->assertStringContainsString('Mẹo bán hàng Tết', $v1->content.$v1->summary);

        $run = AiRun::withoutGlobalScopes()->where('task_id', $task->id)->firstOrFail();
        $this->assertSame('task_execution', $run->type);
        $this->assertSame('succeeded', $run->status);

        $this->get(route('tasks.show', $task))->assertOk()
            ->assertSee('Nghiệm thu')->assertSee('v1');

        $this->post(route('tasks.deliverable.accept', $task), ['comment' => 'Ổn'])
            ->assertRedirect(route('tasks.show', $task));
        $task->refresh();
        $this->assertSame('done', $task->status);
        $this->assertSame('accepted', $task->execution_status);
        $this->assertNotEmpty($task->result_summary);
    }

    public function test_redo_with_feedback_and_human_edit_create_new_versions(): void
    {
        $task = $this->agentTask('seo_specialist');
        $this->actingAs($this->users['team_leader'])->post(route('tasks.execute', $task));

        $this->post(route('tasks.execute', $task), ['feedback' => 'Thêm từ khóa dài'])->assertSessionHas('success');
        $task->refresh();
        $this->assertSame(2, $task->deliverable_version);
        $this->assertSame('task_revision', AiRun::withoutGlobalScopes()->where('task_id', $task->id)->latest('id')->first()->type);
        $this->assertDatabaseHas('task_comments', ['task_id' => $task->id]);

        $this->get(route('tasks.deliverable.edit', $task))->assertOk();
        $this->put(route('tasks.deliverable.update', $task), [
            'summary' => 'Bản chỉnh tay', 'content' => "## Từ khóa\n\n- a\n- b\n\n<script>alert(1)</script>",
        ])->assertRedirect(route('tasks.show', $task));

        $v3 = $task->fresh()->latestDeliverable();
        $this->assertSame(3, $v3->version);
        $this->assertSame('human', $v3->source);
        $this->assertStringNotContainsString('<script>', $v3->html());

        $this->get(route('tasks.show', ['task' => $task, 'v' => 1]))->assertOk();
    }

    /** AI đã trả lời (đã tính tiền) nhưng nội dung hỏng → run lỗi nhưng token & chi phí vẫn được ghi để báo cáo đúng. */
    public function test_tokens_are_recorded_even_when_ai_output_is_unusable(): void
    {
        $this->app->instance(\App\Services\Ai\Adapters\MockAdapter::class, new class implements \App\Services\Ai\Adapters\ProviderAdapter {
            public function generate(\App\Models\AiProvider $provider, \App\Services\Ai\GenerateRequest $request): \App\Services\Ai\GenerateResponse
            {
                return new \App\Services\Ai\GenerateResponse('', 1200, 800, 'claude-sonnet-5-5');
            }

            public function healthCheck(\App\Models\AiProvider $provider): string
            {
                return 'ok';
            }
        });
        Agent::withoutGlobalScopes()->where('code', 'content_writer')->update(['model' => 'claude-sonnet-5-5']);
        $task = $this->agentTask();

        $this->actingAs($this->users['manager'])->post(route('tasks.execute', $task));

        $run = AiRun::withoutGlobalScopes()->where('task_id', $task->id)->firstOrFail();
        $this->assertSame('failed', $run->status);
        $this->assertSame(1200, $run->input_tokens);
        $this->assertSame(800, $run->output_tokens);
        $this->assertGreaterThan(0, (float) $run->estimated_cost);
        $this->assertSame('failed', $task->fresh()->execution_status);

        // Báo cáo theo hạng mục: tính vào "Agent làm nhiệm vụ", ghi nhận là lần lỗi vẫn tốn tiền
        $report = \App\Support\UsageReport::range(\Carbon\CarbonImmutable::today()->subDays(6), \Carbon\CarbonImmutable::today());
        $this->assertSame(1, $report['categories']['task']['failed']);
        $this->assertSame((float) round($run->estimated_cost, 4), $report['categories']['task']['wasted']);
        $this->get('/reports/usage?preset=7d')->assertOk()->assertSee('Agent làm nhiệm vụ')->assertSee('vẫn tốn');
    }

    public function test_permissions_and_business_rules(): void
    {
        $task = $this->agentTask();
        $this->actingAs($this->users['marketer'])->post(route('tasks.execute', $task))->assertForbidden();

        $userTask = Task::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Việc của người', 'status' => 'todo',
            'assignee_type' => 'user', 'assignee_id' => $this->users['marketer']->id,
        ]);
        $this->actingAs($this->users['manager'])->post(route('tasks.execute', $userTask))->assertForbidden();

        // Agent bị tắt → không chạy
        Agent::withoutGlobalScopes()->where('code', 'content_writer')->update(['enabled' => false]);
        $this->from(route('tasks.show', $task))->post(route('tasks.execute', $task))->assertSessionHas('error');
        $this->assertNull($task->fresh()->execution_status);

        // Chưa có kết quả → không nghiệm thu được
        $this->post(route('tasks.deliverable.accept', $task))->assertSessionHas('error');
    }

    public function test_bulk_execute_for_approved_plan_and_api(): void
    {
        $plan = AiPlan::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'KH Tết', 'input' => ['goal' => 'x'],
            'status' => 'approved', 'current_version' => 1, 'requested_by' => $this->users['manager']->id,
        ]);
        $a = $this->agentTask('research_analyst', ['ai_plan_id' => $plan->id, 'title' => 'Nghiên cứu đối thủ']);
        $b = $this->agentTask('seo_specialist', ['ai_plan_id' => $plan->id, 'title' => 'Bộ từ khóa']);

        $this->actingAs($this->users['manager'])->get(route('ai.plans.show', $plan))->assertOk()
            ->assertSee('Giao Agent thực hiện 2 nhiệm vụ');
        $this->post(route('ai.plans.execute', $plan))->assertSessionHas('success');
        $this->assertSame('review', $a->fresh()->status);
        $this->assertSame('review', $b->fresh()->status);

        // Lần hai: không còn gì để giao
        $this->post(route('ai.plans.execute', $plan))->assertSessionHas('error');

        // API
        $c = $this->agentTask('content_writer', ['title' => 'Bài API']);
        $this->postJson("/api/v1/tasks/{$c->id}/execute")->assertStatus(202)->assertJsonStructure(['data' => ['run_id']]);
        $this->getJson("/api/v1/tasks/{$c->id}/deliverables")->assertOk()->assertJsonPath('data.versions.0.version', 1);
        $this->postJson("/api/v1/tasks/{$c->id}/deliverable/accept")->assertOk();
        $this->assertSame('done', $c->fresh()->status);

        $this->actingAs($this->users['marketer'])->postJson("/api/v1/tasks/{$a->id}/execute")->assertForbidden();
    }
}
