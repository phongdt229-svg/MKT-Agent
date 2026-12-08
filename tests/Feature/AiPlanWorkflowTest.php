<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiPlan;
use App\Models\AiProvider;
use App\Models\AiRun;
use App\Models\Approval;
use App\Models\Task;
use App\Services\Ai\Adapters\MockAdapter;
use App\Services\Ai\GenerateRequest;
use App\Services\Ai\GenerateResponse;
use App\Services\Ai\ProviderException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class AiPlanWorkflowTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
    }

    private function requestPlan(array $headers = []): AiPlan
    {
        Sanctum::actingAs($this->users['marketer']);
        $campaign = $this->campaign();
        $res = $this->postJson('/api/v1/ai/plans', [
            'campaign_id' => $campaign->id,
            'objective' => 'Tăng khách hàng tiềm năng B2B trong quý 1',
            'channels' => ['website', 'email'],
            'budget' => ['amount' => 50000000, 'currency' => 'VND'],
        ], $headers);

        $res->assertStatus(202)->assertJsonStructure(['data' => ['plan_id', 'run_id', 'status_url'], 'meta' => ['request_id']]);

        return AiPlan::withoutGlobalScopes()->find($res->json('data.plan_id'));
    }

    public function test_plan_is_generated_versioned_and_sent_for_approval(): void
    {
        $plan = $this->requestPlan();

        $this->assertSame('pending_approval', $plan->status);
        $this->assertSame(1, $plan->current_version);
        $this->assertCount(3, $plan->versions()->first()->content['tasks']);

        $run = AiRun::withoutGlobalScopes()->where('ai_plan_id', $plan->id)->first();
        $this->assertSame('succeeded', $run->status);
        $this->assertSame('mock', $run->model);
        $this->assertNotNull($run->input_tokens);
        $this->assertSame(1, $run->agent_version);

        $approval = Approval::withoutGlobalScopes()->where('subject_id', $plan->id)->first();
        $this->assertSame('pending', $approval->status);
        $this->assertSame(0, Task::withoutGlobalScopes()->count(), 'Không được tạo nhiệm vụ trước khi duyệt');

        $this->getJson("/api/v1/ai/runs/{$run->uuid}")->assertOk()->assertJsonPath('data.status', 'succeeded');
    }

    public function test_requester_cannot_approve_own_plan(): void
    {
        $plan = $this->requestPlan();
        $approval = $plan->approvals()->first();

        // manager có quyền duyệt nhưng tạo đề xuất → không được tự duyệt
        Sanctum::actingAs($this->users['manager']);
        $this->postJson('/api/v1/ai/plans', ['objective' => 'Một mục tiêu khác đủ dài'])->assertStatus(202);
        $own = Approval::withoutGlobalScopes()->where('requested_by', $this->users['manager']->id)->first();
        $this->postJson("/api/v1/approvals/{$own->id}/decision", ['action' => 'approve'])
            ->assertStatus(403)->assertJsonPath('error.code', 'SELF_APPROVAL_FORBIDDEN');

        // marketer không có quyền duyệt
        Sanctum::actingAs($this->users['marketer']);
        $this->postJson("/api/v1/approvals/{$approval->id}/decision", ['action' => 'approve'])->assertForbidden();
    }

    public function test_approval_creates_tasks_exactly_once(): void
    {
        $plan = $this->requestPlan();
        $approval = $plan->approvals()->first();

        Sanctum::actingAs($this->users['reviewer']);
        $this->postJson("/api/v1/approvals/{$approval->id}/decision", ['action' => 'approve', 'comment' => 'OK'])
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $tasks = Task::withoutGlobalScopes()->where('ai_plan_id', $plan->id)->get();
        $this->assertCount(3, $tasks);
        $this->assertTrue($tasks->every(fn ($t) => $t->source === 'ai_plan' && $t->status === 'todo' && $t->campaign_id === $plan->campaign_id));
        $this->assertSame('agent', $tasks->firstWhere('title', 'Lập bộ từ khóa SEO')->assignee_type);

        // Gửi lại quyết định: bị chặn, không tạo trùng
        $this->postJson("/api/v1/approvals/{$approval->id}/decision", ['action' => 'approve'])->assertStatus(409);
        $this->assertSame(3, Task::withoutGlobalScopes()->where('ai_plan_id', $plan->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'approval.approved']);
    }

    public function test_tasks_are_not_assigned_to_disabled_agents(): void
    {
        $plan = $this->requestPlan();
        Agent::withoutGlobalScopes()->where('code', 'seo_specialist')->update(['enabled' => false]);

        Sanctum::actingAs($this->users['reviewer']);
        $this->postJson("/api/v1/approvals/{$plan->approvals()->first()->id}/decision", ['action' => 'approve'])->assertOk();

        $seoTask = Task::withoutGlobalScopes()->where('title', 'Lập bộ từ khóa SEO')->first();
        $this->assertNull($seoTask->assignee_type);
    }

    public function test_request_changes_produces_new_version_and_resubmits(): void
    {
        $plan = $this->requestPlan();
        $approval = $plan->approvals()->first();

        Sanctum::actingAs($this->users['reviewer']);
        $this->postJson("/api/v1/approvals/{$approval->id}/decision", ['action' => 'request_changes'])
            ->assertStatus(422)->assertJsonPath('error.code', 'COMMENT_REQUIRED');
        $this->postJson("/api/v1/approvals/{$approval->id}/decision", ['action' => 'request_changes', 'comment' => 'Thêm kênh email'])
            ->assertOk();

        $plan->refresh();
        $this->assertSame(2, $plan->current_version);
        $this->assertSame('pending_approval', $plan->status);
        $this->assertStringContainsString('Đã cập nhật theo nhận xét', $plan->versions()->first()->content['summary']);
        $this->assertSame('pending', $approval->fresh()->status);
        $this->assertSame(2, $approval->fresh()->subject_version);
        $this->assertSame(2, $plan->versions()->count(), 'Phiên bản cũ phải được giữ lại');
        $this->assertEquals(['submitted', 'changes_requested', 'resubmitted'], $approval->events()->pluck('action')->all());
    }

    public function test_reject_requires_reason_and_closes_plan(): void
    {
        $plan = $this->requestPlan();
        $approval = $plan->approvals()->first();
        Sanctum::actingAs($this->users['reviewer']);

        $this->postJson("/api/v1/approvals/{$approval->id}/decision", ['action' => 'reject'])->assertStatus(422);
        $this->postJson("/api/v1/approvals/{$approval->id}/decision", ['action' => 'reject', 'comment' => 'Không phù hợp'])->assertOk();

        $this->assertSame('rejected', $plan->fresh()->status);
        $this->assertSame(1, AiRun::withoutGlobalScopes()->count(), 'Đề xuất bị từ chối không được tự chạy lại');
    }

    public function test_human_edit_creates_new_version(): void
    {
        $plan = $this->requestPlan();
        $content = $plan->versions()->first()->content;
        $content['tasks'] = [['title' => 'Nhiệm vụ do người sửa', 'agent_code' => 'không_tồn_tại', 'priority' => 'urgent']];

        $this->putJson("/api/v1/ai/plans/{$plan->id}", ['content' => $content, 'note' => 'Rút gọn'])->assertCreated();

        $plan->refresh();
        $latest = $plan->versions()->first();
        $this->assertSame(2, $latest->version);
        $this->assertSame('human', $latest->source);
        $this->assertNull($latest->content['tasks'][0]['agent_code'], 'Agent không hợp lệ phải bị loại bỏ');
        $this->assertSame(2, $plan->approvals()->first()->subject_version);
    }

    public function test_idempotency_key_prevents_duplicate_plans(): void
    {
        $a = $this->requestPlan(['Idempotency-Key' => 'abc-123']);
        $b = $this->requestPlan(['Idempotency-Key' => 'abc-123']);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, AiPlan::withoutGlobalScopes()->count());
    }

    public function test_provider_failure_is_recorded_safely(): void
    {
        $this->app->bind(MockAdapter::class, fn () => new class extends MockAdapter
        {
            public function generate(AiProvider $provider, GenerateRequest $request): GenerateResponse
            {
                throw new ProviderException('Provider đang giới hạn tốc độ. Vui lòng thử lại sau.', 'RATE_LIMITED', true);
            }
        });

        $plan = $this->requestPlan();
        $run = AiRun::withoutGlobalScopes()->first();

        $this->assertSame('failed', $plan->status);
        $this->assertSame('failed', $run->status);
        $this->assertSame('RATE_LIMITED', $run->error_code);
        $this->assertSame(0, Approval::withoutGlobalScopes()->count());
    }

    public function test_invalid_ai_output_fails_run(): void
    {
        $this->app->bind(MockAdapter::class, fn () => new class extends MockAdapter
        {
            public function generate(AiProvider $provider, GenerateRequest $request): GenerateResponse
            {
                return new GenerateResponse('Xin lỗi, tôi không thể trả JSON.', 10, 10);
            }
        });

        $plan = $this->requestPlan();
        $this->assertSame('failed', $plan->status);
        $this->assertSame('INVALID_OUTPUT', AiRun::withoutGlobalScopes()->first()->error_code);
    }

    public function test_plan_unavailable_when_manager_agent_disabled(): void
    {
        Agent::withoutGlobalScopes()->where('code', 'ai_manager')->update(['enabled' => false]);
        Sanctum::actingAs($this->users['marketer']);

        $this->postJson('/api/v1/ai/plans', ['objective' => 'Mục tiêu đủ dài để hợp lệ'])
            ->assertStatus(422)->assertJsonPath('error.code', 'AI_MANAGER_UNAVAILABLE');
    }

    public function test_daily_run_limit(): void
    {
        config(['ai.max_runs_per_user_per_day' => 1]);
        $this->requestPlan();

        $this->postJson('/api/v1/ai/plans', ['objective' => 'Mục tiêu thứ hai đủ dài'])
            ->assertStatus(429)->assertJsonPath('error.code', 'AI_RUN_LIMIT');
    }

    public function test_validation_error_format(): void
    {
        Sanctum::actingAs($this->users['marketer']);
        $this->postJson('/api/v1/ai/plans', ['objective' => 'ngắn'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['objective']], 'meta' => ['request_id']]);
    }
}
