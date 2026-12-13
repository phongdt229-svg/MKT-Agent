<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\Organization;
use App\Models\SocialPost;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['media.disk' => 'local']);
        $this->setUpOrganization();
    }

    private function upload(User $user, array $files, array $extra = [])
    {
        return $this->actingAs($user)->from('/media')->post('/media', ['files' => $files] + $extra);
    }

    public function test_upload_image_and_document_stored_privately_with_server_name(): void
    {
        $this->upload($this->users['marketer'], [
            UploadedFile::fake()->image('Ảnh sản phẩm.png', 640, 480),
            UploadedFile::fake()->create('bao-gia.pdf', 50, 'application/pdf'),
        ])->assertRedirect('/media')->assertSessionHas('success');

        $this->assertSame(2, MediaAsset::withoutGlobalScopes()->count());
        $img = MediaAsset::withoutGlobalScopes()->where('kind', 'image')->firstOrFail();
        $this->assertSame('Ảnh sản phẩm.png', $img->original_name);
        $this->assertSame(640, $img->width);
        $this->assertStringStartsWith("media/{$this->org->id}/", $img->path);
        $this->assertStringNotContainsString('sản phẩm', $img->path); // tên trên đĩa do server tạo
        Storage::disk('local')->assertExists($img->path);
        $this->assertSame('document', MediaAsset::withoutGlobalScopes()->where('original_name', 'bao-gia.pdf')->value('kind'));

        $this->actingAs($this->users['marketer'])->get('/media')->assertOk()->assertSee('Ảnh sản phẩm.png');
        $this->actingAs($this->users['marketer'])->get('/media?kind=document')->assertOk()->assertSee('bao-gia.pdf')->assertDontSee('Ảnh sản phẩm.png');
    }

    public function test_rejects_dangerous_or_fake_files(): void
    {
        $this->upload($this->users['marketer'], [UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;')])->assertSessionHasErrors('files.0');
        $this->upload($this->users['marketer'], [UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])->assertSessionHasErrors('files.0');
        // đuôi .jpg nhưng nội dung là HTML → bị chặn theo MIME thật
        // (dùng file thật: file giả của Laravel báo MIME theo tên chứ không theo nội dung)
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, '<html><body><script>alert(1)</script></body></html>');
        $this->upload($this->users['marketer'], [new UploadedFile($tmp, 'anh.jpg', 'image/jpeg', null, true)])->assertSessionHas('error');
        $this->assertSame(0, MediaAsset::withoutGlobalScopes()->count());

        // auditor không có quyền tải lên
        $this->upload($this->users['auditor'], [UploadedFile::fake()->image('a.png')])->assertStatus(403);
    }

    public function test_file_served_only_inside_organization_with_safe_headers(): void
    {
        $this->upload($this->users['marketer'], [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->create('b.pdf', 5, 'application/pdf')]);
        $img = MediaAsset::withoutGlobalScopes()->where('kind', 'image')->firstOrFail();
        $doc = MediaAsset::withoutGlobalScopes()->where('kind', 'document')->firstOrFail();

        $res = $this->actingAs($this->users['auditor'])->get("/media/{$img->id}/file")->assertOk();
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString("default-src 'none'", (string) $res->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('attachment', (string) $this->actingAs($this->users['auditor'])->get("/media/{$doc->id}/file")->headers->get('Content-Disposition'));

        $other = Organization::create(['name' => 'Khác']);
        $outsider = User::factory()->create(['organization_id' => $other->id, 'role' => 'admin']);
        $this->actingAs($outsider)->get("/media/{$img->id}/file")->assertNotFound();
        $this->actingAs($outsider)->get('/media')->assertOk()->assertDontSee('a.png');
        auth()->logout();
        $this->get("/media/{$img->id}/file")->assertRedirect('/login');
    }

    public function test_attach_files_to_task_and_history(): void
    {
        $task = Task::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Thiết kế banner', 'status' => 'todo', 'priority' => 'normal',
            'assignee_type' => 'user', 'assignee_id' => $this->users['marketer']->id, 'created_by' => $this->users['manager']->id,
        ]);
        $this->actingAs($this->users['marketer'])->post("/tasks/{$task->id}/attachments", ['files' => [UploadedFile::fake()->image('banner.jpg')]])
            ->assertRedirect("/tasks/{$task->id}");

        $this->assertSame(1, $task->attachments()->count());
        $this->assertSame('banner.jpg', $task->histories()->where('field', 'attachments')->value('new_value'));
        $this->actingAs($this->users['manager'])->get("/tasks/{$task->id}")->assertOk()->assertSee('banner.jpg');

        // auditor không được sửa nhiệm vụ → không đính kèm được
        $this->actingAs($this->users['auditor'])->post("/tasks/{$task->id}/attachments", ['files' => [UploadedFile::fake()->image('x.jpg')]])->assertStatus(403);
    }

    public function test_delete_rules(): void
    {
        $this->upload($this->users['marketer'], [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png')]);
        [$a, $b] = MediaAsset::withoutGlobalScopes()->orderBy('id')->get()->all();

        // người khác (không phải quản lý) không xóa được
        $this->actingAs($this->users['reviewer'])->from('/media')->delete("/media/{$a->id}")->assertSessionHas('error');
        Storage::disk('local')->assertExists($a->path);

        // ảnh đang dùng trong bài chưa đăng → không xóa được
        SocialPost::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'created_by' => $this->users['marketer']->id, 'title' => 'Bài', 'type' => 'photo', 'media_ids' => [$b->id],
        ]);
        $this->actingAs($this->users['marketer'])->from('/media')->delete("/media/{$b->id}")->assertSessionHas('error');
        $this->assertNotNull(MediaAsset::withoutGlobalScopes()->find($b->id));

        $this->actingAs($this->users['marketer'])->delete("/media/{$a->id}")->assertRedirect();
        Storage::disk('local')->assertMissing($a->path);
        $this->assertNull(MediaAsset::withoutGlobalScopes()->find($a->id));
        // quản lý xóa được file của người khác (khi không còn dùng)
        SocialPost::withoutGlobalScopes()->update(['status' => 'published']);
        $this->actingAs($this->users['manager'])->delete("/media/{$b->id}")->assertRedirect();
        $this->assertSame(0, MediaAsset::withoutGlobalScopes()->count());
    }
}
