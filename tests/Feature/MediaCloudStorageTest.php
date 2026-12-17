<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Studio\Publishing\FacebookPublisher;
use App\Support\CloudUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

/** Thư viện file trên R2 (riêng tư, link ký tạm) và dung lượng R2 — disk giả lập, không gọi Cloudflare thật. */
class MediaCloudStorageTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        Storage::fake('r2_media');
        Storage::disk('r2_media')->buildTemporaryUrlsUsing(
            fn ($path, $expiration, $options) => 'https://signed.example.com/'.$path.'?exp='.$expiration->getTimestamp().'&'.http_build_query($options));
        config(['media.disk' => 'r2_media']);
        $this->setUpOrganization();
    }

    private function upload(array $files)
    {
        return $this->actingAs($this->users['marketer'])->from('/media')->post('/media', ['files' => $files]);
    }

    public function test_upload_goes_to_private_cloud_and_is_served_by_signed_link(): void
    {
        $this->upload([UploadedFile::fake()->image('Ảnh sản phẩm.png', 640, 480), UploadedFile::fake()->create('bao-gia.pdf', 50, 'application/pdf')])
            ->assertRedirect('/media');
        [$image, $pdf] = MediaAsset::withoutGlobalScopes()->orderBy('id')->get()->all();

        $this->assertSame(['r2_media', 'r2_media'], [$image->disk, $pdf->disk]);
        $this->assertMatchesRegularExpression('#^media/'.$this->org->id.'/\d{4}/\d{2}/[0-9a-f-]{36}\.png$#', $image->path); // tên ngẫu nhiên
        Storage::disk('r2_media')->assertExists([$image->path, $pdf->path]);
        $this->assertSame([], Storage::disk('local')->allFiles()); // server không giữ file
        $this->assertSame([640, 480], [$image->width, $image->height]); // đọc kích thước từ file tạm

        // Mở file: chuyển tới link ký tạm, ảnh xem trực tiếp, tài liệu tải về
        $loc = $this->actingAs($this->users['marketer'])->get(route('media.file', $image))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://signed.example.com/'.$image->path.'?exp=', $loc);
        $this->assertStringContainsString('ResponseContentDisposition='.urlencode('inline; filename*=UTF-8\'\''.rawurlencode('Ảnh sản phẩm.png')), $loc);
        $this->assertStringContainsString('ResponseContentType=image%2Fpng', $loc);
        $loc = $this->actingAs($this->users['marketer'])->get(route('media.file', ['media' => $image, 'download' => 1]))->headers->get('Location');
        $this->assertStringContainsString(rawurlencode('attachment;'), $loc);
        $loc = $this->actingAs($this->users['marketer'])->get(route('media.file', $pdf))->headers->get('Location');
        $this->assertStringContainsString(rawurlencode('attachment;'), $loc);

        // Chưa đăng nhập: không cấp link
        auth()->logout();
        $this->get(route('media.file', $image))->assertRedirect('/login');

        // Xóa file khỏi Thư viện: xóa luôn trên R2
        $this->actingAs($this->users['marketer'])->delete(route('media.destroy', $pdf))->assertRedirect();
        Storage::disk('r2_media')->assertMissing($pdf->path);
    }

    public function test_facebook_photo_upload_reads_file_from_cloud(): void
    {
        $this->upload([UploadedFile::fake()->image('a.jpg', 50, 50)]);
        $asset = MediaAsset::withoutGlobalScopes()->firstOrFail();
        $live = SocialAccount::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'Fanpage thật', 'page_id' => '12345',
            'mode' => 'live', 'access_token' => 'EAAB-token', 'enabled' => true]);
        Http::fake(['graph.facebook.com/*/12345/photos' => Http::response(['id' => 'p1', 'post_id' => '12345_111'])]);
        $post = SocialPost::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'created_by' => $this->users['marketer']->id,
            'title' => 'Ảnh', 'type' => 'photo', 'message' => 'Xin chào', 'media_ids' => [$asset->id], 'social_account_id' => $live->id]);

        $this->assertSame('12345_111', app(FacebookPublisher::class)->publishPost($live, $post)->postId);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/12345/photos')
            && str_contains($r->body(), Storage::disk('r2_media')->get($asset->path)));
    }

    public function test_move_media_command_copies_then_deletes_local(): void
    {
        config(['media.disk' => 'local']);
        $this->upload([UploadedFile::fake()->image('cu.png', 20, 20)]);
        $asset = MediaAsset::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('local', $asset->disk);

        $this->artisan('media:move-to-cloud')->expectsOutputToContain('MEDIA_DISK hiện là "local"')->assertFailed();

        config(['media.disk' => 'r2_media']);
        $this->artisan('media:move-to-cloud', ['--dry-run' => true])->expectsOutputToContain('[Xem trước] Sẽ chuyển 1 file')->assertSuccessful();
        Storage::disk('r2_media')->assertMissing($asset->path);

        $this->artisan('media:move-to-cloud')->expectsOutputToContain('Đã chuyển 1 file')->assertSuccessful();
        Storage::disk('r2_media')->assertExists($asset->path);
        Storage::disk('local')->assertExists($asset->path); // mặc định giữ bản trên server
        $this->assertSame('r2_media', $asset->fresh()->disk);
        $this->actingAs($this->users['marketer'])->get(route('media.file', $asset))->assertRedirect();

        // Chạy lại với --delete-local: xóa bản trên server đã có trên R2
        $this->artisan('media:move-to-cloud', ['--delete-local' => true])->expectsOutputToContain('Đã xóa 1 file trên server')->assertSuccessful();
        Storage::disk('local')->assertMissing($asset->path);
        Storage::disk('r2_media')->assertExists($asset->path);
    }

    public function test_settings_page_shows_r2_usage_and_warns_near_free_limit(): void
    {
        Storage::fake('r2', ['url' => 'https://cdn.example.com']);
        config(['studio.storage_disk' => 'r2', 'filesystems.disks.r2.bucket' => 'videos', 'filesystems.disks.r2_media.bucket' => 'media-private']);
        Storage::disk('r2')->put('studio/1-abc/v1/final.mp4', str_repeat('v', 3 * 1048576));
        Storage::disk('r2_media')->put('media/1/2026/12/x.png', str_repeat('m', 1048576));
        $page = route('admin.video_settings');

        $this->actingAs($this->users['admin'])->get($page)->assertOk()
            ->assertSee('Dung lượng R2')->assertSee('4,0 MB')->assertSee('Video 3,0 MB')->assertSee('Thư viện file 1,0 MB')
            ->assertSee('R2, riêng tư')->assertDontSee('Đã dùng');

        // Số liệu được lưu tạm: thêm file chưa thấy ngay, bấm "Làm mới" mới tính lại
        Storage::disk('r2')->put('studio/1-abc/v1/scene-01.mp4', str_repeat('v', 1048576));
        $this->actingAs($this->users['admin'])->get($page)->assertSee('4,0 MB');
        $this->actingAs($this->users['admin'])->get($page.'?refresh_usage=1')->assertSee('5,0 MB');

        // Gần hết hạn mức miễn phí: cảnh báo
        config(['studio.cloud_free_gb' => 0.005]);
        CloudUsage::forget();
        $this->actingAs($this->users['admin'])->get($page)->assertSee('⚠️ Đã dùng', false);

        // Video và Thư viện chung một bucket: chỉ đếm một lần
        config(['filesystems.disks.r2_media.bucket' => 'videos']);
        $this->assertNotNull(CloudUsage::summary(true));
    }

    public function test_no_usage_row_when_everything_is_on_server_disk(): void
    {
        config(['media.disk' => 'local', 'studio.storage_disk' => 'public']);
        $this->assertNull(CloudUsage::summary());
        $this->actingAs($this->users['admin'])->get(route('admin.video_settings'))->assertOk()
            ->assertDontSee('Dung lượng R2')->assertSee('MEDIA_DISK=r2_media');
    }
}
