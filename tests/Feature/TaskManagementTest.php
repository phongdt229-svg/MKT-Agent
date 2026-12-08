<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class TaskManagementTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
    }

    private function createTask(array $data = []): Task
    {
        Sanctum::actingAs($this->users['manager']);
        $res = $this->postJson('/api/v1/tasks', $data + ['title' => 'Viết bài blog'])->assertCreated();

        return Task::find($res->json('data.id'));
    }

    public function test_manager_creates_task_in_campaign_with_history_and_envelope(): void
    {
        $campaign = $this->campaign();
        Sanctum::actingAs($this->users['manager']);

        $res = $this->postJson("/api/v1/campaigns/{$campaign->id}/tasks", [
            'title' => 'Lập bộ từ khóa', 'priority' => 'high', 'assignee_type' => 'user', 'assignee_id' => $this->users['marketer']->id,
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.campaign_id', $campaign->id)
            ->assertJsonPath('data.status', 'todo')
            ->assertJsonStructure(['data', 'meta' => ['request_id']]);
        $this->assertDatabaseHas('task_histories', ['task_id' => $res->json('data.id'), 'field' => 'created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'task.created']);
    }

    public function test_marketer_cannot_create_or_assign_tasks(): void
    {
        Sanctum::actingAs($this->users['marketer']);
        $this->postJson('/api/v1/tasks', ['title' => 'X'])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $task = $this->createTask();
        Sanctum::actingAs($this->users['marketer']);
        $this->postJson("/api/v1/tasks/{$task->id}/assign", ['assignee_type' => 'user', 'assignee_id' => $this->users['marketer']->id])
            ->assertForbidden();
    }

    public function test_state_machine_rejects_invalid_transition(): void
    {
        $task = $this->createTask();
        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'done'])
            ->assertStatus(422)->assertJsonPath('error.code', 'INVALID_TRANSITION');

        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'review'])->assertOk();
        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'done'])->assertOk()->assertJsonPath('data.status', 'done');
        $this->assertSame(3, $task->histories()->where('field', 'status')->count());
    }

    public function test_blocked_requires_reason(): void
    {
        $task = $this->createTask();
        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'blocked'])
            ->assertStatus(422)->assertJsonPath('error.code', 'BLOCKED_REASON_REQUIRED');
        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'blocked', 'reason' => 'Chờ brief'])
            ->assertOk()->assertJsonPath('data.blocked_reason', 'Chờ brief');
    }

    public function test_done_requires_deliverable_when_configured(): void
    {
        $task = $this->createTask(['requires_deliverable' => true]);
        foreach (['in_progress', 'review'] as $s) {
            $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => $s])->assertOk();
        }
        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'done'])
            ->assertStatus(422)->assertJsonPath('error.code', 'DELIVERABLE_REQUIRED');

        $this->patchJson("/api/v1/tasks/{$task->id}", ['result_summary' => 'Đã có 4 bài'])->assertOk();
        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'done'])->assertOk();
    }

    public function test_assignee_can_progress_own_task_but_not_change_deadline_or_finish(): void
    {
        $task = $this->createTask(['assignee_type' => 'user', 'assignee_id' => $this->users['marketer']->id, 'due_at' => '2027-01-10 10:00:00']);

        Sanctum::actingAs($this->users['marketer']);
        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'in_progress'])->assertOk();
        $this->patchJson("/api/v1/tasks/{$task->id}", ['due_at' => '2030-01-01', 'result_summary' => 'Xong bản nháp'])->assertOk();
        $this->assertSame('2027-01-10', $task->fresh()->due_at->toDateString());
        $this->assertSame('Xong bản nháp', $task->fresh()->result_summary);

        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'review'])->assertOk();
        $this->postJson("/api/v1/tasks/{$task->id}/transition", ['status' => 'done'])->assertStatus(403);
    }

    public function test_marketer_only_sees_own_tasks(): void
    {
        $mine = $this->createTask(['title' => 'Của tôi', 'assignee_type' => 'user', 'assignee_id' => $this->users['marketer']->id]);
        $other = $this->createTask(['title' => 'Người khác']);

        Sanctum::actingAs($this->users['marketer']);
        $ids = collect($this->getJson('/api/v1/tasks')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($mine->id));
        $this->assertFalse($ids->contains($other->id));
        $this->getJson("/api/v1/tasks/{$other->id}")->assertForbidden();
    }

    public function test_cannot_assign_disabled_agent(): void
    {
        $agent = Agent::withoutGlobalScopes()->where('code', 'content_writer')->first();
        $agent->update(['enabled' => false]);
        $task = $this->createTask();

        $this->postJson("/api/v1/tasks/{$task->id}/assign", ['assignee_type' => 'agent', 'assignee_id' => $agent->id])
            ->assertStatus(422)->assertJsonPath('error.code', 'AGENT_UNAVAILABLE');
    }

    public function test_subtask_must_share_parent_campaign(): void
    {
        $a = $this->campaign(['name' => 'A']);
        $b = $this->campaign(['name' => 'B']);
        $parent = $this->createTask(['campaign_id' => $a->id]);

        $this->postJson('/api/v1/tasks', ['title' => 'Con', 'campaign_id' => $b->id, 'parent_id' => $parent->id])
            ->assertStatus(422)->assertJsonPath('error.code', 'PARENT_CAMPAIGN_MISMATCH');
    }

    public function test_data_is_isolated_between_organizations(): void
    {
        $task = $this->createTask();
        $otherOrg = Organization::create(['name' => 'Other']);
        $outsider = User::factory()->create(['organization_id' => $otherOrg->id, 'role' => 'admin']);

        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/tasks/{$task->id}")->assertNotFound();
        $this->assertCount(0, $this->getJson('/api/v1/tasks')->json('data'));
        $this->assertCount(0, $this->getJson('/api/v1/campaigns')->json('data'));
    }

    public function test_filters_by_status_and_overdue(): void
    {
        $this->createTask(['title' => 'Quá hạn', 'due_at' => now()->subDay()->toDateTimeString()]);
        $this->createTask(['title' => 'Còn hạn', 'due_at' => now()->addDays(3)->toDateTimeString()]);

        $titles = collect($this->getJson('/api/v1/tasks?due=overdue')->json('data'))->pluck('title');
        $this->assertEquals(['Quá hạn'], $titles->all());
    }
}
