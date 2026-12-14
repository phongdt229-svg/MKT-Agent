<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiProvider;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class ProviderAgentTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private const SECRET = 'sk-ant-test-SUPERSECRET-9f3a';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
    }

    public function test_api_key_is_encrypted_masked_and_never_returned_or_logged(): void
    {
        Sanctum::actingAs($this->users['admin']);
        $res = $this->postJson('/api/v1/providers', [
            'name' => 'Gemini', 'type' => 'gemini', 'default_model' => 'gemini-3.5-flash-lite', 'api_key' => self::SECRET,
        ])->assertCreated();

        $this->assertStringNotContainsString(self::SECRET, $res->getContent());
        $res->assertJsonPath('data.has_api_key', true)->assertJsonPath('data.api_key_masked', '••••••••9f3a');

        $raw = DB::table('ai_providers')->where('id', $res->json('data.id'))->value('api_key');
        $this->assertNotSame(self::SECRET, $raw);
        $this->assertSame(self::SECRET, AiProvider::withoutGlobalScopes()->find($res->json('data.id'))->api_key);

        $list = $this->getJson('/api/v1/providers')->assertOk();
        $this->assertStringNotContainsString(self::SECRET, $list->getContent());
        $this->assertStringNotContainsString(self::SECRET, json_encode(AuditLog::withoutGlobalScopes()->get()->toArray()));
    }

    public function test_empty_api_key_on_update_keeps_existing_key(): void
    {
        Sanctum::actingAs($this->users['admin']);
        $id = $this->postJson('/api/v1/providers', [
            'name' => 'Gemini', 'type' => 'gemini', 'default_model' => 'gemini-3.5-flash-lite', 'api_key' => self::SECRET,
        ])->json('data.id');

        $this->patchJson("/api/v1/providers/{$id}", ['name' => 'Gemini 2', 'api_key' => ''])->assertOk();
        $this->assertSame(self::SECRET, AiProvider::withoutGlobalScopes()->find($id)->api_key);
    }

    public function test_only_admin_can_configure_providers(): void
    {
        Sanctum::actingAs($this->users['manager']);
        $this->getJson('/api/v1/providers')->assertOk(); // manager được xem
        $this->postJson('/api/v1/providers', ['name' => 'X', 'type' => 'mock', 'default_model' => 'm'])->assertForbidden();

        Sanctum::actingAs($this->users['marketer']);
        $this->getJson('/api/v1/providers')->assertForbidden();
    }

    public function test_disabling_provider_warns_about_dependent_agents(): void
    {
        Sanctum::actingAs($this->users['admin']);
        $this->patchJson("/api/v1/providers/{$this->mockProvider->id}", ['enabled' => false])
            ->assertOk()->assertJsonCount(1, 'meta.warnings');

        $this->assertFalse(Agent::withoutGlobalScopes()->where('code', 'ai_manager')->first()->isUsable());
    }

    public function test_provider_connection_test_records_result(): void
    {
        Sanctum::actingAs($this->users['admin']);
        $this->postJson("/api/v1/providers/{$this->mockProvider->id}/test")->assertOk()->assertJsonPath('data.ok', true);
        $this->assertSame('ok', $this->mockProvider->fresh()->last_check_status);

        config(['ai.gemini.api_key' => null]); // không dùng key thật trong .env
        $noKey = AiProvider::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'NoKey', 'type' => 'gemini', 'default_model' => 'gemini-3.5-flash-lite',
        ]);
        $this->postJson("/api/v1/providers/{$noKey->id}/test")->assertOk()->assertJsonPath('data.ok', false);
        $this->assertSame('failed', $noKey->fresh()->last_check_status);
    }

    public function test_agent_config_change_bumps_version_with_snapshot(): void
    {
        Sanctum::actingAs($this->users['manager']);
        $res = $this->postJson('/api/v1/agents', [
            'name' => 'Email Specialist', 'code' => 'email_specialist', 'role' => 'Email marketing',
            'provider_id' => $this->mockProvider->id, 'capabilities' => ['email'],
            'output_schema' => ['type' => 'object'],
        ])->assertCreated()->assertJsonPath('data.version', 1);
        $id = $res->json('data.id');

        $this->patchJson("/api/v1/agents/{$id}", ['system_instructions' => 'Viết email ngắn gọn'])->assertOk()->assertJsonPath('data.version', 2);
        $this->patchJson("/api/v1/agents/{$id}", ['enabled' => false])->assertOk()->assertJsonPath('data.version', 2);
        $this->patchJson("/api/v1/agents/{$id}", ['code' => 'doi_ma'])->assertStatus(422);

        $this->assertSame(2, Agent::withoutGlobalScopes()->find($id)->versions()->count());
    }

    public function test_agent_code_must_be_unique(): void
    {
        Sanctum::actingAs($this->users['admin']);
        $this->postJson('/api/v1/agents', ['name' => 'Dup', 'code' => 'ai_manager', 'role' => 'x'])
            ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }
}
