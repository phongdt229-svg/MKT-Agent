<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiRun;
use App\Models\VideoUsage;
use App\Support\AgentCostReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class AgentCostReportTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private Agent $writer;

    private Agent $seo;

    private Agent $director;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00'));
        $this->setUpOrganization();
        $agent = fn ($code) => Agent::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('code', $code)->first();
        $this->writer = $agent('content_writer');
        $this->seo = $agent('seo_specialist');
        $this->director = Agent::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'code' => config('studio.video_agent_code'),
            'name' => 'Đạo diễn phim AI', 'role' => 'Phim', 'provider_id' => $this->mockProvider->id, 'enabled' => true]);

        // Writer: 14/12 $0,10 + $0,05 (1 lỗi); 15/12 $0,20; tháng 11: $1,00. SEO: 15/12 $0,30. Không gắn Agent: 15/12 $0,02
        $this->aiRun($this->writer, '2026-12-14 09:00', 0.10);
        $this->aiRun($this->writer, '2026-12-14 15:00', 0.05, 'failed');
        $this->aiRun($this->writer, '2026-12-15 08:00', 0.20);
        $this->aiRun($this->writer, '2026-11-20 08:00', 1.00);
        $this->aiRun($this->seo, '2026-12-15 09:00', 0.30);
        $this->aiRun(null, '2026-12-15 09:30', 0.02);
        // Làm phim: tính cho Đạo diễn phim AI
        foreach (['2026-12-14 10:00' => 0.80, '2026-12-15 10:00' => 1.20] as $at => $cost) {
            $u = VideoUsage::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'provider' => 'gemini', 'model' => 'veo',
                'resolution' => '720p', 'scene' => 1, 'seconds' => 8, 'cost_usd' => $cost]);
            $u->forceFill(['created_at' => $at])->save();
        }
    }

    private function aiRun(?Agent $agent, string $at, float $cost, string $status = 'succeeded'): void
    {
        $run = AiRun::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'type' => 'task_execution', 'agent_id' => $agent?->id, 'model' => 'mock',
            'status' => $status, 'input_tokens' => 1000, 'output_tokens' => 500, 'estimated_cost' => $cost,
            'requested_by' => $this->users['manager']->id,
        ]);
        $run->forceFill(['created_at' => $at])->save();
    }

    public function test_costs_per_agent_by_day_month_and_year(): void
    {
        $day = AgentCostReport::build(CarbonImmutable::parse('2026-12-14'), CarbonImmutable::parse('2026-12-15'), 'day');
        $agents = $day['agents']->keyBy('id');
        $this->assertEqualsWithDelta(0.35, $agents[$this->writer->id]['cost'], 1e-9);
        $this->assertSame(1, $agents[$this->writer->id]['failed']);
        $this->assertEqualsWithDelta(0.15, $agents[$this->writer->id]['series']['2026-12-14'], 1e-9);
        $this->assertEqualsWithDelta(2.00, $agents[$this->director->id]['video_cost'], 1e-9);
        $this->assertSame(2, $agents[$this->director->id]['clips']);
        $this->assertEqualsWithDelta(0.02, $agents[AgentCostReport::NO_AGENT]['cost'], 1e-9);
        $this->assertSame($this->director->id, $day['agents']->first()['id']); // tốn nhất lên đầu
        $this->assertEqualsWithDelta(2.67, $day['total'], 1e-9);
        $this->assertEqualsWithDelta(0.95, $day['matrix']['2026-12-14']['total'], 1e-9);
        $this->assertEqualsWithDelta(1.72, $day['matrix']['2026-12-15']['total'], 1e-9);
        $this->assertSame('2026-12-15', $day['peak']['key']);
        $this->assertEqualsWithDelta($day['total'], collect($day['matrix'])->sum('total'), 1e-9); // ma trận cộng đúng tổng

        $month = AgentCostReport::build(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-15'), 'month');
        $w = $month['agents']->firstWhere('id', $this->writer->id);
        $this->assertEqualsWithDelta(1.00, $w['series']['2026-11'], 1e-9);
        $this->assertEqualsWithDelta(0.35, $w['series']['2026-12'], 1e-9);

        $year = AgentCostReport::build(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-15'), 'year');
        $this->assertSame(['2026'], array_map('strval', array_keys($year['matrix'])));
        $this->assertSame('2026', $year['peak']['key']);
        $this->assertEqualsWithDelta(3.67, $year['matrix']['2026']['total'], 1e-9);

        $only = AgentCostReport::build(CarbonImmutable::parse('2026-12-14'), CarbonImmutable::parse('2026-12-15'), 'day', $this->writer->id);
        $this->assertCount(1, $only['agents']);
        $this->assertEqualsWithDelta(0.35, $only['total'], 1e-9);
        $this->assertSame(2, $only['agents'][0]['rows']['2026-12-14']['runs']);
    }

    public function test_page_csv_and_permissions(): void
    {
        $page = $this->actingAs($this->users['manager'])->get('/reports/agent-costs?from=2026-12-14&to=2026-12-15&group=day')->assertOk();
        $page->assertSee('Chi phí theo Agent')->assertSee('Đạo diễn phim AI')->assertSee('Không gắn Agent')
            ->assertSee('$2,67')->assertSee('15/12/2026')->assertSee('Bảng chi phí theo ngày × Agent');

        $this->get("/reports/agent-costs?from=2026-12-14&to=2026-12-15&group=day&agent={$this->writer->id}")->assertOk()
            ->assertSee('Chi phí theo Agent: Writer')->assertSee('Chi tiết theo ngày')->assertSee('$0,35');
        foreach (['/reports/agent-costs?group=month&preset=12m', '/reports/agent-costs?group=year&preset=year', '/reports/agent-costs?agent=abc', '/reports/agent-costs?agent=999999'] as $url) {
            $this->get($url)->assertOk();
        }

        $csv = $this->get('/reports/agent-costs/export?from=2026-12-14&to=2026-12-15&group=day')->assertOk()->streamedContent();
        $this->assertStringContainsString('15/12/2026,Writer,content_writer,1,1,0,1000,500,0.2', $csv);
        $this->assertStringContainsString('Đạo diễn phim AI', $csv);

        $this->actingAs($this->users['auditor'])->get('/reports/agent-costs')->assertOk();
        $this->actingAs($this->users['marketer'])->get('/reports/agent-costs')->assertForbidden();
        $this->actingAs($this->users['team_leader'])->get('/reports/agent-costs/export')->assertForbidden();
    }
}
