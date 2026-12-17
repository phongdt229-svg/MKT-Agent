<?php

namespace Tests\Feature;

use App\Models\VideoProject;
use App\Support\VideoStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

/** Chỉ giữ file video N ngày gần nhất trên kho lưu trữ (disk R2 giả lập). */
class PruneOldVideosTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private const CDN = 'https://cdn.example.com';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('r2', ['url' => self::CDN]);
        config(['studio.storage_disk' => 'r2', 'studio.retention_days' => 20]);
        $this->setUpOrganization();
    }

    /** Tạo video có 2 cảnh + file đã ghép, file mang ngày sửa $daysAgo ngày trước. */
    private function videoWithFiles(string $status, int $daysAgo): VideoProject
    {
        $video = VideoProject::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Video '.$status, 'brief' => 'x', 'status' => $status,
            'duration_seconds' => 16, 'requested_by' => $this->users['marketer']->id,
            'script' => ['title' => 'T', 'logline' => 'L', 'music' => 'M', 'call_to_action' => 'C', 'notes' => ['N'], 'scenes' => [['duration_seconds' => 8, 'visual' => 'a', 'video_prompt' => 'p', 'voiceover' => 'v', 'on_screen_text' => 't'], ['duration_seconds' => 8, 'visual' => 'b', 'video_prompt' => 'p', 'voiceover' => 'v', 'on_screen_text' => 't']]],
        ]);
        $dir = VideoStorage::dir($video->id, 1);
        $clips = [];
        foreach ([1, 2] as $n) {
            $path = sprintf('%s/scene-%02d.mp4', $dir, $n);
            VideoStorage::put($path, str_repeat('x', 100));
            $clips[] = ['status' => 'done', 'seconds' => 8, 'path' => $path, 'url' => VideoStorage::url($path)];
        }
        VideoStorage::put($dir.'/final.mp4', 'FINAL');
        foreach (Storage::disk('r2')->allFiles($dir) as $f) {
            touch(Storage::disk('r2')->path($f), now()->subDays($daysAgo)->getTimestamp());
        }
        $video->forceFill(['video_clips' => ['clips' => $clips], 'video_url' => VideoStorage::url($dir.'/final.mp4').'?v=123',
            'rendered_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $video->fresh();
    }

    public function test_deletes_only_files_older_than_retention_and_keeps_busy_videos(): void
    {
        $old = $this->videoWithFiles('published', 25);
        $recent = $this->videoWithFiles('pending_approval', 5);
        $scheduled = $this->videoWithFiles('scheduled', 30);
        $oldDir = VideoStorage::projectDir($old->id);

        // Xem trước: không xóa gì
        $this->artisan('video:prune', ['--dry-run' => true])->expectsOutputToContain('[Xem trước] Sẽ xóa 1 video · 3 file')->assertSuccessful();
        $this->assertCount(3, Storage::disk('r2')->allFiles($oldDir));

        $this->artisan('video:prune')->expectsOutputToContain('Đã xóa 1 video · 3 file · 0 MB (cũ hơn 20 ngày). Giữ lại 1 video')->assertSuccessful();
        $this->assertSame([], Storage::disk('r2')->allFiles($oldDir));
        $this->assertCount(3, Storage::disk('r2')->allFiles(VideoStorage::projectDir($recent->id))); // trong 20 ngày
        $this->assertCount(3, Storage::disk('r2')->allFiles(VideoStorage::projectDir($scheduled->id))); // đã hẹn giờ đăng, cần file

        $old->refresh();
        $this->assertNotEmpty($old->video_clips['video_pruned_at']);
        $this->assertSame(['pruned', 'pruned'], array_column($old->video_clips['clips'], 'status'));
        $this->assertSame('published', $old->status); // dữ liệu video vẫn giữ
        $this->assertArrayNotHasKey('video_pruned_at', $recent->fresh()->video_clips);

        // Trang video báo file đã xóa thay vì trình phát hỏng
        $this->actingAs($this->users['admin'])->get(route('studio.show', $old))->assertOk()
            ->assertSee('File video đã tự xóa')->assertDontSee('final.mp4');
        $this->actingAs($this->users['admin'])->get(route('studio.show', $recent))->assertOk()->assertDontSee('File video đã tự xóa');

        // Chạy lại: không còn gì để xóa
        $this->artisan('video:prune')->expectsOutputToContain('Đã xóa 0 video')->assertSuccessful();
    }

    public function test_days_option_and_disabled(): void
    {
        $video = $this->videoWithFiles('published', 10);
        $dir = VideoStorage::projectDir($video->id);

        config(['studio.retention_days' => 0]);
        $this->artisan('video:prune')->expectsOutputToContain('đang tắt')->assertSuccessful();
        $this->assertCount(3, Storage::disk('r2')->allFiles($dir));

        $this->artisan('video:prune', ['--days' => 7])->expectsOutputToContain('Đã xóa 1 video')->assertSuccessful();
        $this->assertSame([], Storage::disk('r2')->allFiles($dir));
    }

    public function test_settings_page_shows_retention(): void
    {
        $this->actingAs($this->users['admin'])->get(route('admin.video_settings'))->assertOk()
            ->assertSee('Chỉ giữ file video')->assertSee('20 ngày gần nhất');
    }

    public function test_admin_buttons_preview_and_delete_with_max_30_days(): void
    {
        $video = $this->videoWithFiles('published', 12);
        $dir = VideoStorage::projectDir($video->id);
        $page = route('admin.video_settings');

        $this->actingAs($this->users['admin'])->get($page)->assertOk()->assertSee('Xem trước')->assertSee('Xóa ngay')->assertSee('max="30"', false);

        // Xem trước: không xóa
        $this->actingAs($this->users['admin'])->from($page)->post(route('admin.video_settings.prune'), ['days' => 10, 'mode' => 'preview'])
            ->assertRedirect($page)->assertSessionHas('prune_result', fn ($r) => $r['preview'] && str_contains(end($r['lines']), 'Sẽ xóa 1 video · 3 file'));
        $this->assertCount(3, Storage::disk('r2')->allFiles($dir));

        // Quá 30 ngày hoặc dưới 1 ngày: không cho
        $this->actingAs($this->users['admin'])->from($page)->post(route('admin.video_settings.prune'), ['days' => 31, 'mode' => 'delete'])->assertSessionHasErrors('days');
        $this->actingAs($this->users['admin'])->from($page)->post(route('admin.video_settings.prune'), ['days' => 0, 'mode' => 'delete'])->assertSessionHasErrors('days');
        // Video 12 ngày tuổi, giữ 30 ngày: không xóa
        $this->actingAs($this->users['admin'])->from($page)->post(route('admin.video_settings.prune'), ['days' => 30, 'mode' => 'delete'])
            ->assertSessionHas('prune_result', fn ($r) => str_contains(end($r['lines']), 'Đã xóa 0 video'));
        $this->assertCount(3, Storage::disk('r2')->allFiles($dir));

        // Quản lý không có quyền
        $this->actingAs($this->users['manager'])->post(route('admin.video_settings.prune'), ['days' => 10, 'mode' => 'delete'])->assertForbidden();
        $this->assertCount(3, Storage::disk('r2')->allFiles($dir));

        // Xóa ngay
        $this->actingAs($this->users['admin'])->from($page)->post(route('admin.video_settings.prune'), ['days' => 10, 'mode' => 'delete'])
            ->assertRedirect($page)->assertSessionHas('prune_result', fn ($r) => ! $r['preview'] && str_contains(end($r['lines']), 'Đã xóa 1 video · 3 file'));
        $this->assertSame([], Storage::disk('r2')->allFiles($dir));
        $this->assertDatabaseHas('audit_logs', ['action' => 'video_settings.videos_pruned']);
        $this->actingAs($this->users['admin'])->get($page)->assertOk(); // trang vẫn mở bình thường sau khi xóa
    }

    public function test_retention_from_env_is_capped_at_30_days(): void
    {
        $this->assertSame(30, config('studio.retention_max_days'));
        putenv('VIDEO_RETENTION_DAYS=90');
        $this->refreshApplication();
        $this->assertSame(30, config('studio.retention_days'));
        putenv('VIDEO_RETENTION_DAYS=30');
    }

    public function test_videos_waiting_for_approval_or_manual_posting_are_kept(): void
    {
        $pending = $this->videoWithFiles('pending_approval', 40);
        $manual = $this->videoWithFiles('awaiting_manual', 40);
        $rejected = $this->videoWithFiles('rejected', 40);

        $this->artisan('video:prune')->expectsOutputToContain('Đã xóa 1 video · 3 file · 0 MB (cũ hơn 20 ngày). Giữ lại 2 video')->assertSuccessful();
        $this->assertCount(3, Storage::disk('r2')->allFiles(VideoStorage::projectDir($pending->id)));
        $this->assertCount(3, Storage::disk('r2')->allFiles(VideoStorage::projectDir($manual->id)));
        $this->assertSame([], Storage::disk('r2')->allFiles(VideoStorage::projectDir($rejected->id)));

        $this->actingAs($this->users['admin'])->get(route('studio.show', $pending))->assertOk()->assertSee('Không tự xóa khi đang chờ duyệt');
    }

    public function test_download_button_gives_attachment_link_from_cloud(): void
    {
        $cdn = self::CDN;
        Storage::disk('r2')->buildTemporaryUrlsUsing(fn ($path, $expiration, $options) => $cdn.'/'.$path.'?signed=1&'.http_build_query($options));
        $video = $this->videoWithFiles('published', 5);
        $expires = $video->rendered_at->copy()->addDays(20)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y');

        $this->actingAs($this->users['admin'])->get(route('studio.show', $video))->assertOk()
            ->assertSee('Tải video về máy')->assertSee(route('studio.download', $video))->assertSee($expires);

        $res = $this->actingAs($this->users['admin'])->get(route('studio.download', $video));
        $res->assertRedirect();
        $location = $res->headers->get('Location');
        $this->assertStringStartsWith(self::CDN.'/'.VideoStorage::dir($video->id, 1).'/final.mp4?signed=1', $location);
        $this->assertStringContainsString(urlencode('attachment; filename="video-published-'.$video->id.'.mp4"'), $location);
        $this->assertDatabaseHas('audit_logs', ['action' => 'video.downloaded']);

        // Người không có quyền xem video
        $this->actingAs($this->users['viewer'] ?? $this->users['auditor'])->get(route('studio.download', $video))->assertStatus(
            ($this->users['viewer'] ?? null) ? 403 : 302);

        // File đã tự xóa: báo lỗi, không tải
        $this->artisan('video:prune', ['--days' => 1])->assertSuccessful();
        $this->actingAs($this->users['admin'])->from(route('studio.show', $video))->get(route('studio.download', $video))
            ->assertRedirect(route('studio.show', $video))->assertSessionHas('error');
    }

    public function test_download_from_server_disk_is_an_attachment(): void
    {
        Storage::fake('public', ['url' => 'http://localhost/storage']);
        config(['studio.storage_disk' => 'public']);
        $video = $this->videoWithFiles('published', 2);

        $res = $this->actingAs($this->users['admin'])->get(route('studio.download', $video));
        $res->assertOk();
        $this->assertStringContainsString('attachment; filename=video-published-'.$video->id.'.mp4', $res->headers->get('Content-Disposition'));
    }
}
