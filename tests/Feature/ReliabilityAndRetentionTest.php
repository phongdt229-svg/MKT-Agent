<?php

namespace Tests\Feature;

use App\Models\AiPlan;
use App\Models\AiProvider;
use App\Models\AiRun;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\VideoProject;
use App\Services\Ai\GenerateRequest;
use App\Services\Ai\ProviderException;
use App\Services\Ai\ProviderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class ReliabilityAndRetentionTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['ai.max_retries' => 0, 'ai.gemini.api_key' => null]);
        $this->setUpOrganization();
    }

    private function geminiProvider(?string $fallback): AiProvider
    {
        return AiProvider::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Gemini', 'type' => 'gemini', 'enabled' => true,
            'base_url' => 'https://gemini.test/v1beta/openai', 'api_key' => 'test-key',
            'default_model' => 'gemini-3.5-flash-lite', 'fallback_model' => $fallback,
        ]);
    }

    private function aiRun(array $attrs = []): AiRun
    {
        return AiRun::withoutGlobalScopes()->create($attrs + [
            'organization_id' => $this->org->id, 'type' => 'video_script', 'model' => 'gemini-3.5-flash-lite',
            'status' => 'running', 'input_summary' => ['title' => 'x'], 'requested_by' => $this->users['marketer']->id,
        ]);
    }

    private function request(): GenerateRequest
    {
        return new GenerateRequest(model: 'gemini-3.5-flash-lite', system: 's', prompt: 'p', task: 'video_script');
    }

    public function test_overloaded_model_falls_back_once_and_run_records_real_model(): void
    {
        Http::fake(fn (Request $r) => $r['model'] === 'gemini-3.5-flash-lite'
            ? Http::response(['error' => 'overloaded'], 503)
            : Http::response(['model' => $r['model'], 'choices' => [['message' => ['content' => '{"ok":true}']]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50]]));

        $run = $this->aiRun();
        $res = app(ProviderManager::class)->generate($run, $this->geminiProvider('gemini-3.6-flash'), $this->request());

        $this->assertSame('{"ok":true}', $res->text);
        $run->refresh();
        $this->assertSame('gemini-3.6-flash', $run->model); // chi phí tính theo model thực dùng
        $this->assertSame('gemini-3.5-flash-lite', $run->input_summary['fallback_from']);
        $this->assertSame('PROVIDER_ERROR', $run->input_summary['fallback_reason']);
        Http::assertSentCount(2);
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('action', 'ai_run.fallback_model')->exists());
    }

    public function test_no_fallback_for_non_temporary_errors_or_without_fallback_model(): void
    {
        Http::fake(['*' => Http::response(['error' => 'bad key'], 401)]);
        try {
            app(ProviderManager::class)->generate($this->aiRun(), $this->geminiProvider('gemini-3.6-flash'), $this->request());
            $this->fail('Phải báo lỗi');
        } catch (ProviderException $e) {
            $this->assertSame('AUTHENTICATION_FAILED', $e->errorCode);
        }
        Http::assertSentCount(1);

        Http::fake(['*' => Http::response([], 503)]);
        $this->expectException(ProviderException::class);
        app(ProviderManager::class)->generate($this->aiRun(), $this->geminiProvider(null), $this->request());
    }

    public function test_recover_stale_marks_interrupted_work_without_republishing(): void
    {
        $fanpage = SocialAccount::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'FP', 'page_id' => 'x', 'mode' => 'mock', 'enabled' => true]);
        $scripting = VideoProject::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'title' => 'A', 'brief' => 'b', 'status' => 'scripting', 'requested_by' => $this->users['marketer']->id]);
        $stuckRun = $this->aiRun(['video_project_id' => $scripting->id, 'started_at' => now()->subHours(2)]);
        $freshRun = $this->aiRun(['video_project_id' => $scripting->id, 'started_at' => now()->subMinutes(5)]);
        $plan = AiPlan::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'title' => 'P', 'input' => ['objective' => 'x'], 'status' => 'generating', 'requested_by' => $this->users['manager']->id, 'idempotency_key' => (string) Str::uuid()]);
        $planRun = $this->aiRun(['type' => 'plan_generation', 'ai_plan_id' => $plan->id, 'started_at' => now()->subHours(3)]);

        $rendering = VideoProject::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'title' => 'B', 'brief' => 'b', 'status' => 'rendering', 'script' => ['scenes' => [['duration_seconds' => 8]]], 'requested_by' => $this->users['marketer']->id]);
        $publishing = VideoProject::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'title' => 'C', 'brief' => 'b', 'status' => 'publishing', 'social_account_id' => $fanpage->id, 'requested_by' => $this->users['marketer']->id]);
        $post = SocialPost::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'title' => 'D', 'message' => 'm', 'status' => 'publishing', 'social_account_id' => $fanpage->id, 'requested_by' => $this->users['marketer']->id]);
        foreach ([$rendering, $publishing, $post] as $m) {
            $m->newQuery()->withoutGlobalScopes()->whereKey($m->id)->update(['updated_at' => now()->subHours(2)]);
        }

        $this->artisan('ai:recover-stale')->assertSuccessful();

        $this->assertSame('failed', $stuckRun->fresh()->status);
        $this->assertSame('INTERRUPTED', $stuckRun->fresh()->error_code);
        $this->assertSame('running', $freshRun->fresh()->status); // chưa quá hạn: không đụng tới
        $this->assertSame('failed', $scripting->fresh()->status);
        $this->assertSame('failed', $planRun->fresh()->status);
        $this->assertSame('failed', $plan->fresh()->status);
        $this->assertSame('script_ready', $rendering->fresh()->status);
        $this->assertSame('publish_failed', $publishing->fresh()->status);
        $this->assertStringContainsString('kiểm tra fanpage', $publishing->fresh()->last_error);
        $this->assertSame('publish_failed', $post->fresh()->status);
    }

    public function test_prune_follows_retention_policy(): void
    {
        config(['retention.notifications_read_days' => 90, 'retention.ai_run_output_days' => 180, 'retention.leads_days' => 0, 'retention.audit_logs_days' => 0]);
        $user = $this->users['manager'];
        foreach ([[100, now()], [100, null], [10, now()]] as $i => [$days, $read]) {
            $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'x', 'data' => ['i' => $i], 'read_at' => $read, 'created_at' => now()->subDays($days)]);
        }
        $old = $this->aiRun(['status' => 'succeeded', 'output' => 'văn bản thô', 'input_tokens' => 10, 'output_tokens' => 5, 'estimated_cost' => 0.01]);
        $old->forceFill(['created_at' => now()->subDays(200)])->save();
        $new = $this->aiRun(['status' => 'succeeded', 'output' => 'mới']);
        $lead = Lead::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'A', 'phone' => '0900000000']);
        $lead->forceFill(['created_at' => now()->subYears(3)])->save();

        $this->artisan('data:prune --dry-run')->assertSuccessful();
        $this->assertSame(3, $user->notifications()->count()); // xem trước: không xóa

        $this->artisan('data:prune')->assertSuccessful();
        $this->assertSame(2, $user->notifications()->count()); // chỉ xóa thông báo đã đọc > 90 ngày
        $this->assertNull($old->fresh()->output);
        $this->assertSame(10, $old->fresh()->input_tokens); // giữ số liệu báo cáo
        $this->assertSame('mới', $new->fresh()->output);
        $this->assertNotNull($lead->fresh()); // khách tiềm năng: giữ (0 = vĩnh viễn)
    }

    public function test_provider_form_saves_fallback_model(): void
    {
        $p = $this->geminiProvider(null);
        $this->actingAs($this->users['admin'])->put("/providers/{$p->id}", ['fallback_model' => 'gemini-3.6-flash'])->assertRedirect();
        $this->assertSame('gemini-3.6-flash', $p->fresh()->fallback_model);
        $this->actingAs($this->users['admin'])->put("/providers/{$p->id}", ['default_model' => 'a', 'fallback_model' => 'a'])->assertSessionHasErrors('fallback_model');
    }
}
