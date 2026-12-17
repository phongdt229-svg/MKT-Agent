<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiProvider;
use App\Models\BrandProduct;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\KnowledgeDoc;
use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\VideoTemplate;
use App\Services\DataTransfer\ConfigTransfer;
use App\Services\DataTransfer\FullPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;
use ZipArchive;

class DataTransferTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local'); // file xem trước không ghi ra storage thật
    }

    private function seedSource(): void
    {
        BrandProfile::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'Góc Phố', 'banned_words' => ['rẻ nhất']]);
        BrandProduct::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'Cà phê sữa đá', 'price' => 29000, 'is_active' => true]);
        KnowledgeDoc::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'title' => 'FAQ', 'category' => 'faq', 'content' => 'Giao 30 phút.', 'is_active' => true]);
        $campaign = $this->campaign(['name' => 'Hè 2027']);
        SocialAccount::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'Góc Phố FB', 'page_id' => '123', 'mode' => 'live', 'access_token' => 'SECRET-PAGE-TOKEN-xyz', 'enabled' => true]);
        $fp = SocialAccount::withoutGlobalScopes()->where('page_id', '123')->first();
        VideoTemplate::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'Mẫu hè', 'brief' => 'Đồ uống mát', 'duration_seconds' => 30, 'social_account_id' => $fp->id, 'campaign_id' => $campaign->id]);
        Agent::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('code', 'content_writer')->update(['system_instructions' => 'Viết ngắn gọn']);
        $this->mockProvider->forceFill(['api_key' => 'SECRET-PROVIDER-KEY'])->save();
    }

    private function exportJson(): string
    {
        $res = $this->actingAs($this->users['admin'])->post('/admin/data-transfer/export', ['sections' => array_keys(ConfigTransfer::SECTIONS)])->assertOk();

        return $res->streamedContent();
    }

    /** Tổ chức đích (giả lập production) có admin riêng. */
    private function target(): array
    {
        $org = Organization::create(['name' => 'Production']);
        $admin = User::factory()->create(['organization_id' => $org->id, 'role' => 'admin']);
        $provider = AiProvider::withoutGlobalScopes()->create(['organization_id' => $org->id, 'name' => 'Mock', 'type' => 'mock', 'default_model' => 'mock', 'enabled' => true]);

        return [$org, $admin, $provider];
    }

    public function test_export_has_config_but_no_secrets(): void
    {
        $this->setUpOrganization();
        $this->seedSource();
        $json = $this->exportJson();

        $data = json_decode($json, true);
        $this->assertSame('mkt-agent-config', $data['format']);
        $this->assertSame('Cà phê sữa đá', $data['sections']['brand']['products'][0]['name']);
        $this->assertSame('123', $data['sections']['templates'][0]['fanpage_page_id']);
        $this->assertStringNotContainsString('SECRET-PAGE-TOKEN', $json);
        $this->assertStringNotContainsString('SECRET-PROVIDER-KEY', $json);
        $this->assertStringNotContainsString('access_token', $json);
        $this->assertStringNotContainsString($this->users['admin']->email, $json);
    }

    public function test_preview_changes_nothing_then_import_creates_and_reimport_updates(): void
    {
        $this->setUpOrganization();
        $this->seedSource();
        $json = $this->exportJson();
        [$org, $admin, $provider] = $this->target();
        $file = fn () => UploadedFile::fake()->createWithContent('config.json', $json);

        $page = $this->actingAs($admin)->post('/admin/data-transfer/preview', ['file' => $file()])->assertOk()->assertSee('Xem trước khi nhập');
        $this->assertSame(0, KnowledgeDoc::withoutGlobalScopes()->where('organization_id', $org->id)->count()); // xem trước: chưa lưu
        $this->assertSame(0, Agent::withoutGlobalScopes()->where('organization_id', $org->id)->count());
        preg_match('/name="token" value="([^"]+)"/', $page->getContent(), $m);

        $this->actingAs($admin)->post('/admin/data-transfer/import', ['token' => $m[1], 'sections' => array_keys(ConfigTransfer::SECTIONS)])
            ->assertRedirect('/admin/data-transfer')->assertSessionHas('success');

        $q = fn ($model) => $model::withoutGlobalScopes()->where('organization_id', $org->id);
        $this->assertSame('Góc Phố', $q(BrandProfile::class)->value('name'));
        $this->assertSame(29000, $q(BrandProduct::class)->first()->price);
        $this->assertSame(1, $q(KnowledgeDoc::class)->count());
        $this->assertSame(1, $q(Campaign::class)->count());
        $fp = $q(SocialAccount::class)->first();
        $this->assertNull($fp->access_token);
        $this->assertFalse($fp->enabled); // đăng thật nhưng chưa có token → tắt
        $tpl = $q(VideoTemplate::class)->first();
        $this->assertSame($fp->id, $tpl->social_account_id); // tham chiếu được nối lại theo page_id / tên
        $this->assertSame($q(Campaign::class)->value('id'), $tpl->campaign_id);
        $writer = $q(Agent::class)->where('code', 'content_writer')->first();
        $this->assertSame('Viết ngắn gọn', $writer->system_instructions);
        $this->assertSame($provider->id, $writer->provider_id);
        $this->assertSame(0, KnowledgeDoc::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('id', '>', 1)->count()); // nguồn không bị đụng

        // Nhập lại: cập nhật, không nhân đôi; token cũ của phiên đã dùng không dùng lại được
        $this->actingAs($admin)->post('/admin/data-transfer/import', ['token' => $m[1], 'sections' => ['brand']])->assertSessionHas('error');
        $page = $this->actingAs($admin)->post('/admin/data-transfer/preview', ['file' => $file()]);
        preg_match('/name="token" value="([^"]+)"/', $page->getContent(), $m2);
        $this->actingAs($admin)->post('/admin/data-transfer/import', ['token' => $m2[1], 'sections' => array_keys(ConfigTransfer::SECTIONS)]);
        $this->assertSame(1, $q(KnowledgeDoc::class)->count());
        $this->assertSame(1, $q(SocialAccount::class)->count());
        $this->assertSame(4, $q(Agent::class)->count());
    }

    public function test_permissions_and_bad_files(): void
    {
        $this->setUpOrganization();
        $this->actingAs($this->users['manager'])->get('/admin/data-transfer')->assertForbidden();
        $this->actingAs($this->users['manager'])->post('/admin/data-transfer/export', ['sections' => ['brand']])->assertForbidden();
        $this->actingAs($this->users['admin'])->post('/admin/data-transfer/preview', ['file' => UploadedFile::fake()->createWithContent('x.json', '{"a":1}')])
            ->assertSessionHasErrors('file');

        // Token phiên nhập gắn với người tải lên: admin khác không dùng được
        $json = $this->exportJson();
        $page = $this->actingAs($this->users['admin'])->post('/admin/data-transfer/preview', ['file' => UploadedFile::fake()->createWithContent('c.json', $json)]);
        preg_match('/name="token" value="([^"]+)"/', $page->getContent(), $m);
        $other = User::factory()->create(['organization_id' => $this->org->id, 'role' => 'admin']);
        $this->actingAs($other)->post('/admin/data-transfer/import', ['token' => $m[1], 'sections' => ['brand']])->assertSessionHas('error');

        // Bản xem trước bỏ dở quá 1 ngày bị dọn ở lần xem trước sau
        $this->travel(2)->days();
        $this->actingAs($this->users['admin'])->post('/admin/data-transfer/preview', ['file' => UploadedFile::fake()->createWithContent('c.json', $json)]);
        $this->assertCount(1, Storage::disk('local')->files('imports'));
    }

    public function test_full_package_rejects_unsafe_zip_and_clears_unreadable_secrets(): void
    {
        $this->setUpOrganization();
        $package = app(FullPackage::class);
        $dir = storage_path('framework/testing');
        @mkdir($dir, 0777, true);

        $bad = "{$dir}/bad.zip";
        $zip = new ZipArchive;
        $zip->open($bad, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'x');
        $zip->close();
        try {
            $package->inspect($bad);
            $this->fail('Phải từ chối gói không có manifest');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('manifest', $e->getMessage());
        }

        $evil = "{$dir}/evil.zip";
        $zip->open($evil, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', json_encode(['format' => FullPackage::FORMAT, 'driver' => 'sqlite']));
        $zip->addFromString('../../evil.php', '<?php echo 1;');
        $zip->close();
        try {
            $package->import($evil);
            $this->fail('Phải chặn đường dẫn ../');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('không hợp lệ', $e->getMessage());
        }
        $this->assertFileDoesNotExist(storage_path('evil.php'));

        // Key mã hóa bằng APP_KEY khác → xóa để nhập lại; key đọc được giữ nguyên
        DB::table('ai_providers')->where('id', $this->mockProvider->id)->update(['api_key' => 'eyJpdiI6ImZha2UifQ==', 'api_key_last4' => 'abcd']);
        $fp = SocialAccount::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'name' => 'FP', 'page_id' => '9', 'mode' => 'live', 'access_token' => 'good-token-1234', 'enabled' => true]);
        $cleared = $package->clearUnreadableSecrets();
        $this->assertSame(["ai_providers#{$this->mockProvider->id}.api_key"], $cleared);
        $this->assertNull(DB::table('ai_providers')->where('id', $this->mockProvider->id)->value('api_key_last4'));
        $this->assertSame('good-token-1234', $fp->fresh()->access_token);
        @unlink($bad);
        @unlink($evil);
    }

    public function test_full_package_includes_media_library_files(): void
    {
        $roots = FullPackage::fileRoots();
        $this->assertSame(storage_path('app/public'), $roots['public']);
        $this->assertSame(storage_path('app/private/media'), $roots['private/media']); // Thư viện file riêng tư

        $dir = storage_path('framework/testing/pkg-'.uniqid());
        @mkdir($dir, 0777, true);
        $zip = new ZipArchive;
        $zip->open("{$dir}/p.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('files/public/studio/1/final.mp4', 'V');
        $zip->addFromString('files/private/media/1/2026/12/a.png', 'M');
        $zip->addFromString('files/private/secret.txt', 'X'); // ngoài Thư viện: bỏ qua
        $zip->close();
        $zip->open("{$dir}/p.zip");
        $out = "{$dir}/out";
        (fn ($z, $d) => $this->extractSafely($z, $d))->call(app(FullPackage::class), $zip, $out);
        $zip->close();

        $this->assertFileExists("{$out}/files/public/studio/1/final.mp4");
        $this->assertSame('M', file_get_contents("{$out}/files/private/media/1/2026/12/a.png"));
        $this->assertFileDoesNotExist("{$out}/files/private/secret.txt");
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }
}
