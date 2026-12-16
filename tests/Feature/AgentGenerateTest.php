<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiProvider;
use App\Models\AiRun;
use App\Services\Ai\AgentDraftBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class AgentGenerateTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private const EMAIL_JOB = 'Viết chuỗi 5 email chăm sóc khách hàng sau khi mua hàng, nhắc dùng sản phẩm và giới thiệu ưu đãi mua lại.';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpOrganization();
    }

    public function test_template_draft_detects_specialty_and_never_reuses_a_code(): void
    {
        $d = AgentDraftBuilder::fromDescription(self::EMAIL_JOB, ['email_agent']);
        $this->assertSame('email', $d['matched'][0]);
        $this->assertSame('Chuyên viên Email Marketing', $d['name']);
        $this->assertSame('email_agent_2', $d['code']);
        $this->assertContains('email_marketing', $d['capabilities']);
        $this->assertStringContainsString(self::EMAIL_JOB, $d['system_instructions']);
        $this->assertStringContainsString('không tự đăng bài, gửi tin nhắn / email hay chi tiền', $d['system_instructions']);
        $this->assertSame(['summary', 'deliverable'], $d['output_schema']['required']);

        $ads = AgentDraftBuilder::fromDescription('Lên kế hoạch chạy quảng cáo Facebook Ads, chia tệp khách và đề xuất ngân sách chạy');
        $this->assertSame('ads', $ads['matched'][0]);

        $none = AgentDraftBuilder::fromDescription('Sắp xếp lịch họp tuần cho cả nhóm');
        $this->assertSame([], $none['matched']);
        $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $none['code']);
        $this->assertSame(['general_marketing'], $none['capabilities']);
    }

    public function test_ai_output_is_sanitized(): void
    {
        $d = AgentDraftBuilder::normalize([
            'name' => '<b>Agent Email</b>', 'code' => 'Email Agent!!', 'role' => 'Email',
            'capabilities' => ['Email Marketing', 123, ''], 'system_instructions' => 'Làm việc cẩn thận.',
            'output_schema' => ['type' => 'object', 'properties' => ['x' => ['type' => 'string']]],
        ], self::EMAIL_JOB, ['email_agent']);
        $this->assertSame('Agent Email', $d['name']);
        $this->assertSame('email_agent_2', $d['code']);
        $this->assertSame(['email_marketing'], $d['capabilities']);
        $this->assertSame(AgentDraftBuilder::OUTPUT_SCHEMA, $d['output_schema']); // luôn đúng cấu trúc hệ thống đọc được
        $this->assertSame('Chuyên viên Email Marketing', AgentDraftBuilder::normalize('rác', self::EMAIL_JOB)['name']);
    }

    public function test_template_mode_prefills_form_without_creating_agent_or_calling_ai(): void
    {
        $before = Agent::withoutGlobalScopes()->count();
        $this->actingAs($this->users['manager'])->get('/agents/generate')->assertOk()->assertSee('Mẫu tự động')->assertSee('AI soạn');

        $res = $this->post('/agents/generate', ['job_description' => self::EMAIL_JOB, 'mode' => 'template']);
        $res->assertRedirect('/agents/create')->assertSessionHas('agent_draft.source', 'template');
        $this->assertSame($before, Agent::withoutGlobalScopes()->count()); // chưa tạo gì
        $this->assertSame(0, AiRun::withoutGlobalScopes()->count());

        $this->get('/agents/create')->assertOk()->assertSee('Bản nháp theo mẫu')->assertSee('Chuyên viên Email Marketing')
            ->assertSee('value="email_agent"', false);

        // Người dùng bấm Lưu → Agent được tạo qua luồng bình thường
        $this->post('/agents', ['name' => 'Chuyên viên Email Marketing', 'code' => 'email_agent', 'role' => 'Email',
            'capabilities' => 'email_marketing, copywriting', 'provider_id' => $this->mockProvider->id, 'enabled' => '1',
            'output_schema' => json_encode(AgentDraftBuilder::OUTPUT_SCHEMA)])->assertRedirect('/agents');
        $this->assertTrue(Agent::withoutGlobalScopes()->where('code', 'email_agent')->exists());
    }

    public function test_ai_mode_records_run_and_falls_back_when_ai_fails(): void
    {
        $this->actingAs($this->users['admin'])->post('/agents/generate', ['job_description' => self::EMAIL_JOB, 'mode' => 'ai'])
            ->assertRedirect('/agents/create')->assertSessionHas('agent_draft.source', 'ai');
        $run = AiRun::withoutGlobalScopes()->latest('id')->first();
        $this->assertSame('agent_draft', $run->type);
        $this->assertSame('succeeded', $run->status);
        $this->assertGreaterThan(0, $run->input_tokens);
        $this->assertSame('Chuyên viên Email Marketing', session()->getOldInput('name'));

        // AI Manager dùng Gemini nhưng Gemini lỗi → dùng bản theo mẫu, ghi lỗi vào AI Run
        $gemini = AiProvider::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'Gemini', 'type' => 'gemini',
            'default_model' => 'gemini-test', 'enabled' => true, 'api_key' => 'test-key']);
        Agent::withoutGlobalScopes()->where('code', 'ai_manager')->update(['provider_id' => $gemini->id]);
        Http::fake(['*' => Http::response(['error' => ['message' => 'API key not valid']], 400)]);
        $this->post('/agents/generate', ['job_description' => self::EMAIL_JOB, 'mode' => 'ai'])
            ->assertRedirect('/agents/create')->assertSessionHas('agent_draft.source', 'template');
        $this->assertStringContainsString('AI soạn không thành công', session('agent_draft')['note']);
        $this->assertSame('failed', AiRun::withoutGlobalScopes()->latest('id')->first()->status);
    }

    public function test_permissions_and_validation(): void
    {
        $this->actingAs($this->users['team_leader'])->get('/agents/generate')->assertForbidden();
        $this->actingAs($this->users['team_leader'])->post('/agents/generate', ['job_description' => self::EMAIL_JOB, 'mode' => 'template'])->assertForbidden();
        $this->actingAs($this->users['manager'])->post('/agents/generate', ['job_description' => 'ngắn', 'mode' => 'template'])->assertSessionHasErrors('job_description');
        $this->post('/agents/generate', ['job_description' => self::EMAIL_JOB, 'mode' => 'hack'])->assertSessionHasErrors('mode');

        Agent::withoutGlobalScopes()->where('code', 'ai_manager')->update(['enabled' => false]);
        $this->get('/agents/generate')->assertSee('Chưa dùng được');
        $this->post('/agents/generate', ['job_description' => self::EMAIL_JOB, 'mode' => 'ai'])->assertRedirect();
        $this->assertSame(0, AiRun::withoutGlobalScopes()->count());
    }
}
