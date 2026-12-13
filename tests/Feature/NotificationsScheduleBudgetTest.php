<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\Agent;
use App\Models\SocialAccount;
use App\Models\Task;
use App\Models\VideoProject;
use App\Models\VideoUsage;
use App\Support\AiBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class NotificationsScheduleBudgetTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private SocialAccount $fanpage;

    protected function setUp(): void
    {
        parent::setUp();
        config(['studio.video.mock_render_seconds' => 0, 'ai.monthly_budget_usd' => 0]);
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

    private function createVideo(array $overrides = []): VideoProject
    {
        $this->actingAs($this->users['marketer'])->post('/studio', $overrides + [
            'title' => 'Video ra mắt', 'brief' => 'Giới thiệu sản phẩm mới cho chủ shop.',
            'duration_seconds' => 120, 'social_account_id' => $this->fanpage->id, 'auto_render' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return VideoProject::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function kinds($user): array
    {
        return $user->fresh()->notifications()->get()->pluck('data.kind')->all();
    }

    /** Giờ Việt Nam cho ô datetime-local. */
    private function vnInput(\DateTimeInterface $t): string
    {
        return \Carbon\Carbon::instance($t)->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i');
    }

    public function test_approval_and_publish_send_notifications_and_bell_works(): void
    {
        $video = $this->createVideo();
        $this->assertSame('pending_approval', $video->status);

        // Người duyệt nhận thông báo, người gửi thì không
        $this->assertContains('approval_requested', $this->kinds($this->users['manager']));
        $this->assertNotContains('approval_requested', $this->kinds($this->users['marketer']));

        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/decision", ['action' => 'approve'])->assertRedirect();
        $this->assertSame('published', $video->fresh()->status);
        $kinds = $this->kinds($this->users['marketer']);
        $this->assertContains('approval_decided', $kinds);
        $this->assertContains('video_published', $kinds);

        // Chuông: đếm chưa đọc, mở 1 thông báo → đánh dấu đã đọc và chuyển tới trang liên quan
        $marketer = $this->users['marketer'];
        $summary = $this->actingAs($marketer)->getJson('/notifications/summary')->assertOk()->json();
        $this->assertSame($marketer->unreadNotifications()->count(), $summary['unread']);
        $this->assertGreaterThan(0, $summary['unread']);

        $n = $marketer->notifications()->first();
        $this->actingAs($marketer)->get("/notifications/{$n->id}/open")->assertRedirect();
        $this->assertNotNull($n->fresh()->read_at);

        // Không mở được thông báo của người khác
        $other = $this->users['manager']->notifications()->first();
        $this->actingAs($marketer)->get("/notifications/{$other->id}/open")->assertNotFound();

        $this->actingAs($marketer)->get('/notifications')->assertOk()->assertSee('Video ra mắt');
        $this->actingAs($marketer)->post('/notifications/read-all')->assertRedirect();
        $this->assertSame(0, $marketer->unreadNotifications()->count());
        $this->actingAs($marketer)->get('/')->assertOk()->assertSee('id="bell"', false);
    }

    public function test_scheduled_video_waits_then_publishes_when_due(): void
    {
        $at = now()->addDays(2)->setSecond(0);
        $video = $this->createVideo(['scheduled_at' => $this->vnInput($at)]);
        $this->assertTrue($video->scheduled_at->equalTo($at->copy()->startOfMinute()));

        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/decision", ['action' => 'approve'])->assertRedirect();
        $video->refresh();
        $this->assertSame('scheduled', $video->status);
        $this->assertNull($video->post_id);
        $this->actingAs($this->users['manager'])->get("/studio/{$video->id}")->assertOk()->assertSee('Đăng ngay');

        // Chưa tới giờ → không đăng
        $this->artisan('studio:publish-scheduled')->assertSuccessful();
        $this->assertSame('scheduled', $video->fresh()->status);

        // Tới giờ → bộ lập lịch đăng
        $this->travelTo($at->copy()->addMinute());
        $this->artisan('studio:publish-scheduled')->assertSuccessful();
        $video->refresh();
        $this->assertSame('published', $video->status);
        $this->assertStringStartsWith('mock_', $video->post_id);

        // Chạy lại không đăng trùng
        $postId = $video->post_id;
        $this->artisan('studio:publish-scheduled')->assertSuccessful();
        $this->assertSame($postId, $video->fresh()->post_id);
    }

    public function test_schedule_rules_and_publish_now(): void
    {
        // Giờ trong quá khứ bị từ chối ngay khi tạo
        $this->actingAs($this->users['marketer'])->post('/studio', [
            'title' => 'X', 'brief' => 'Y', 'duration_seconds' => 120, 'scheduled_at' => $this->vnInput(now()->subHour()),
        ])->assertSessionHasErrors('scheduled_at');

        $video = $this->createVideo();
        $this->assertNull($video->scheduled_at);

        // Hẹn giờ trước khi duyệt
        $at = now()->addDay()->setSecond(0);
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/schedule", ['action' => 'set', 'scheduled_at' => $this->vnInput($at)])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotNull($video->fresh()->scheduled_at);

        // "Đăng ngay" chỉ khi đã duyệt + hẹn giờ
        $this->actingAs($this->users['marketer'])->post("/studio/{$video->id}/schedule", ['action' => 'now']);
        $this->assertNull($video->fresh()->post_id);

        // Người không có quyền không hẹn giờ được
        $this->actingAs($this->users['auditor'])->post("/studio/{$video->id}/schedule", ['action' => 'clear'])->assertForbidden();

        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/decision", ['action' => 'approve']);
        $this->assertSame('scheduled', $video->fresh()->status);

        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/schedule", ['action' => 'now'])->assertRedirect();
        $video->refresh();
        $this->assertSame('published', $video->status);

        // Đã đăng → khóa lịch
        $this->actingAs($this->users['manager'])->post("/studio/{$video->id}/schedule", ['action' => 'set', 'scheduled_at' => $this->vnInput(now()->addDays(3))]);
        $this->assertSame('published', $video->fresh()->status);
    }

    public function test_calendar_shows_holidays_videos_and_deadlines(): void
    {
        $video = $this->createVideo(['scheduled_at' => $this->vnInput(now()->addDay()->setTime(9, 0))]);
        Task::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Viết bài Noel', 'status' => 'todo', 'priority' => 'medium',
            'due_at' => now()->addDays(3), 'created_by' => $this->users['manager']->id,
        ]);

        $month = now()->addDay()->format('Y-m');
        $res = $this->actingAs($this->users['manager'])->get('/calendar?month='.$month)->assertOk();
        $res->assertSee('Video ra mắt')->assertSee('Lập kế hoạch với AI');
        $this->actingAs($this->users['manager'])->get('/calendar?month=2026-12')->assertOk()->assertSee('Giáng sinh');
        $this->actingAs($this->users['manager'])->get('/calendar?month=bad')->assertOk();
    }

    public function test_budget_alerts_once_and_blocks_spending(): void
    {
        // Chỉ Admin (users.manage) chỉnh được hạn mức
        $this->actingAs($this->users['marketer'])->put('/admin/budget', ['ai_monthly_budget_usd' => 1, 'budget_alert_percent' => 80])->assertForbidden();
        $this->actingAs($this->users['admin'])->put('/admin/budget', ['ai_monthly_budget_usd' => 1, 'budget_alert_percent' => 80])->assertRedirect();
        $this->assertSame(1.0, AiBudget::limit($this->org->id));

        $usage = fn (float $cost) => VideoUsage::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'provider' => 'gemini', 'model' => 'veo', 'seconds' => 8, 'cost_usd' => $cost,
        ]);
        $alerts = fn () => DatabaseNotification::query()->where('data->kind', 'budget_alert')->where('notifiable_id', $this->users['manager']->id)->count();

        $usage(0.5);
        $this->assertSame(0, $alerts());
        $usage(0.35); // 85% → cảnh báo
        $this->assertSame(1, $alerts());
        $usage(0.01); // vẫn mức cảnh báo → không gửi lại
        $this->assertSame(1, $alerts());
        $this->assertSame('warning', AiBudget::status($this->org->id)['level']);
        $this->actingAs($this->users['manager'])->get('/')->assertSee('budget-banner', false);
        $this->assertNotContains('budget_alert', $this->kinds($this->users['marketer']));

        $usage(0.2); // hết ngân sách
        $this->assertSame(2, $alerts());
        $this->assertSame('exceeded', AiBudget::status($this->org->id)['level']);

        try {
            AiBudget::assertCanSpend($this->org->id);
            $this->fail('Phải chặn khi hết ngân sách');
        } catch (BusinessRuleException $e) {
            $this->assertSame('AI_BUDGET_EXCEEDED', $e->errorCode);
        }

        // Không viết kịch bản / làm phim mới khi hết ngân sách
        $this->actingAs($this->users['marketer'])->post('/studio', [
            'title' => 'Bị chặn', 'brief' => 'Y', 'duration_seconds' => 120, 'auto_render' => '1',
        ]);
        $blocked = VideoProject::withoutGlobalScopes()->where('title', 'Bị chặn')->first();
        $this->assertTrue($blocked === null || ($blocked->script === null && ! $blocked->hasVideo()));
        $this->assertSame(0, \App\Models\AiRun::withoutGlobalScopes()->whereIn('video_project_id', VideoProject::withoutGlobalScopes()->where('title', 'Bị chặn')->pluck('id'))->count());
        $this->actingAs($this->users['marketer'])->get('/')->assertSee('budget-banner', false);

        // Nâng hạn mức → hết chặn, được cảnh báo lại theo mức mới
        $this->actingAs($this->users['admin'])->put('/admin/budget', ['ai_monthly_budget_usd' => 100, 'budget_alert_percent' => 80])->assertRedirect();
        $this->assertNull(AiBudget::blockReason($this->org->id));
        $this->actingAs($this->users['manager'])->get('/reports/usage')->assertOk()->assertSee('id="budget"', false);
    }

    public function test_overdue_reminder_is_sent_once_per_day(): void
    {
        $task = Task::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Báo cáo tuần', 'status' => 'in_progress', 'priority' => 'medium',
            'due_at' => now()->subDay(), 'created_by' => $this->users['manager']->id,
            'assignee_type' => 'user', 'assignee_id' => $this->users['marketer']->id,
        ]);
        Task::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Đã xong', 'status' => 'done', 'priority' => 'medium',
            'due_at' => now()->subDay(), 'created_by' => $this->users['manager']->id,
        ]);
        $count = fn () => DatabaseNotification::query()->where('data->kind', 'task_overdue')->count();
        $before = $count();

        $this->artisan('tasks:notify-overdue')->assertSuccessful();
        $this->assertSame($before + 2, $count()); // người tạo + người được giao
        $this->artisan('tasks:notify-overdue')->assertSuccessful();
        $this->assertSame($before + 2, $count());
        $this->assertContains('task_overdue', $this->kinds($this->users['marketer']));
        $this->assertSame($task->id, $this->users['marketer']->notifications()->where('data->kind', 'task_overdue')->first()->data['meta']['task_id']);
    }
}
