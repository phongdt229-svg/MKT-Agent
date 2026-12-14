<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\VideoBulkController;
use App\Models\Agent;
use App\Models\AiRun;
use App\Models\SocialAccount;
use App\Models\VideoProject;
use App\Models\VideoTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class VideoBulkTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private SocialAccount $fanpage;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['studio.video.mock_render_seconds' => 0, 'studio.video.driver' => 'mock']);
        $this->setUpOrganization();
        foreach (['script_writer' => 'Biên kịch AI', 'video_producer' => 'Đạo diễn phim AI', 'fanpage_manager' => 'Quản lý Fanpage'] as $code => $name) {
            Agent::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'code' => $code, 'name' => $name, 'role' => $name,
                'provider_id' => $this->mockProvider->id, 'enabled' => true,
            ]);
        }
        $this->fanpage = SocialAccount::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Fanpage Test', 'page_id' => 'demo', 'mode' => 'mock', 'enabled' => true,
        ]);
    }

    public function test_parses_one_video_per_line(): void
    {
        $this->assertSame([
            ['title' => 'Cà phê sữa đá', 'brief' => 'vị đậm'],
            ['title' => 'Bạc xỉu', 'brief' => ''],
            ['title' => 'Trà đào', 'brief' => 'mát | lạnh'],
        ], VideoBulkController::parseItems("Cà phê sữa đá | vị đậm\n\n  Bạc xỉu  \n| không tên\nTrà đào | mát | lạnh"));
    }

    public function test_preview_then_confirm_creates_videos_with_schedule(): void
    {
        $form = [
            'items' => "Cà phê sữa đá | vị đậm\nBạc xỉu | ngọt nhẹ\nTrà đào",
            'brief' => 'Quán cà phê Góc Phố, quận 1.',
            'duration_seconds' => 30,
            'social_account_id' => $this->fanpage->id,
            'start_at' => now('Asia/Ho_Chi_Minh')->addDay()->setTime(9, 0)->format('Y-m-d\TH:i'),
            'every_hours' => 24,
        ];

        // Xem trước: chưa tạo gì, chưa gọi AI
        $this->actingAs($this->users['marketer'])->post('/studio/bulk', $form)
            ->assertOk()->assertSee('Xem trước: 3 video')->assertSee('Xác nhận giao 3 video');
        $this->assertSame(0, VideoProject::withoutGlobalScopes()->count());
        $this->assertSame(0, AiRun::withoutGlobalScopes()->count());

        $this->actingAs($this->users['marketer'])->post('/studio/bulk', $form + ['confirm' => '1'])->assertRedirect('/studio');
        $videos = VideoProject::withoutGlobalScopes()->orderBy('id')->get();
        $this->assertCount(3, $videos);
        $this->assertSame(['Cà phê sữa đá', 'Bạc xỉu', 'Trà đào'], $videos->pluck('title')->all());
        $this->assertStringContainsString('Góc Phố', $videos[0]->brief);
        $this->assertStringContainsString('vị đậm', $videos[0]->brief);
        $this->assertFalse($videos[0]->auto_render); // mặc định không tự làm phim
        $this->assertSame(24.0, (float) $videos[0]->scheduled_at->diffInHours($videos[1]->scheduled_at));
        $this->assertSame(3, AiRun::withoutGlobalScopes()->where('type', 'video_script')->count());
        $this->assertSame(['script_ready'], $videos->map->fresh()->pluck('status')->unique()->values()->all()); // có kịch bản, chờ người bấm làm phim
    }

    public function test_limits_and_permissions(): void
    {
        $this->actingAs($this->users['reviewer'])->get('/studio/bulk')->assertForbidden();
        $this->actingAs($this->users['marketer'])->post('/studio/bulk', [
            'items' => implode("\n", array_map(fn ($i) => "Video {$i}", range(1, 21))), 'duration_seconds' => 30,
        ])->assertSessionHasErrors('items');

        config(['ai.max_runs_per_user_per_day' => 2]);
        $this->actingAs($this->users['marketer'])->post('/studio/bulk', [
            'items' => "A\nB\nC", 'duration_seconds' => 30, 'confirm' => '1',
        ])->assertSessionHasErrors('items');
        $this->assertSame(0, VideoProject::withoutGlobalScopes()->count());
    }

    public function test_templates_save_use_and_delete(): void
    {
        $this->actingAs($this->users['marketer'])->post('/studio/templates', [
            'name' => 'Đồ uống hè', 'brief' => 'Quán cà phê Góc Phố', 'duration_seconds' => 30, 'social_account_id' => $this->fanpage->id,
        ])->assertRedirect();
        $tpl = VideoTemplate::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(30, $tpl->duration_seconds);

        $this->actingAs($this->users['marketer'])->get('/studio')->assertOk()->assertSee('Bắt đầu từ mẫu')->assertSee('Đồ uống hè');
        $this->actingAs($this->users['marketer'])->get('/studio/bulk')->assertOk()->assertSee('Đồ uống hè');

        $video = VideoProject::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Bánh mì', 'brief' => 'Bánh mì nướng', 'duration_seconds' => 60, 'tone' => 'vui',
        ]);
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/template", ['name' => 'Bánh mì 1 phút'])->assertRedirect();
        $this->assertSame('vui', VideoTemplate::withoutGlobalScopes()->where('name', 'Bánh mì 1 phút')->value('tone'));

        $this->actingAs($this->users['marketer'])->delete("/studio/templates/{$tpl->id}")->assertRedirect();
        $this->assertSame(1, VideoTemplate::withoutGlobalScopes()->count());
    }
}
