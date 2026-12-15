<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\Studio\Video\GeminiVideoGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class VideoSettingsTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private const KEY = 'AIzaTestKeyForVideo_1234567890abcd';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['studio.video.gemini.api_key' => 'env-key-from-dotenv-000000000000', 'studio.video.gemini.base_url' => 'https://gemini.test']);
        $this->setUpOrganization();
    }

    public function test_admin_key_overrides_env_and_is_stored_encrypted(): void
    {
        $this->assertSame('env-key-from-dotenv-000000000000', GeminiVideoGenerator::settings($this->org->id)['api_key']); // chưa nhập → lấy .env

        $this->actingAs($this->users['admin'])->put('/admin/video-settings', ['video_api_key' => ' '.self::KEY.' '])->assertRedirect();
        $org = $this->org->fresh();
        $this->assertSame(self::KEY, $org->video_api_key);
        $this->assertSame('abcd', $org->video_api_key_last4);
        $this->assertSame('organization', $org->videoApiKeySource());
        $this->assertSame(self::KEY, GeminiVideoGenerator::settings($this->org->id)['api_key']); // ưu tiên key trên giao diện

        $raw = DB::table('organizations')->where('id', $this->org->id)->value('video_api_key');
        $this->assertStringNotContainsString(self::KEY, $raw); // mã hóa trong DB
        $this->assertStringNotContainsString(self::KEY, json_encode(AuditLog::withoutGlobalScopes()->get()->toArray()));
        $this->assertStringNotContainsString(self::KEY, json_encode($org->toArray()));

        $page = $this->actingAs($this->users['admin'])->get('/admin/video-settings')->assertOk();
        $page->assertSee('••••abcd')->assertDontSee(self::KEY);

        // Xóa key riêng → dùng lại .env
        $this->actingAs($this->users['admin'])->put('/admin/video-settings', ['clear' => '1'])->assertRedirect();
        $this->assertNull($this->org->fresh()->video_api_key);
        $this->assertSame('env-key-from-dotenv-000000000000', GeminiVideoGenerator::settings($this->org->id)['api_key']);

        config(['studio.video.gemini.api_key' => null]);
        $this->assertNull(GeminiVideoGenerator::settings($this->org->id)['api_key']);
    }

    public function test_only_admin_can_manage_and_bad_input_rejected(): void
    {
        $this->actingAs($this->users['manager'])->get('/admin/video-settings')->assertForbidden();
        $this->actingAs($this->users['manager'])->put('/admin/video-settings', ['video_api_key' => self::KEY])->assertForbidden();
        $this->actingAs($this->users['admin'])->put('/admin/video-settings', ['video_api_key' => 'ngan'])->assertSessionHasErrors('video_api_key');
        $this->actingAs($this->users['admin'])->put('/admin/video-settings', ['video_api_key' => 'co khoang trang trong key 12345'])->assertSessionHasErrors('video_api_key');
        $this->assertNull($this->org->fresh()->video_api_key);
    }

    public function test_check_key_calls_model_list_only(): void
    {
        $this->actingAs($this->users['admin'])->put('/admin/video-settings', ['video_api_key' => self::KEY]);
        Http::fake(['gemini.test/v1beta/models*' => Http::sequence()->push(['models' => []], 200)->push(['error' => 'bad'], 400)]);
        $this->actingAs($this->users['admin'])->post('/admin/video-settings/test')->assertSessionHas('success');
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', self::KEY) && str_contains($r->url(), '/v1beta/models'));
        $this->assertSame('ok', $this->org->fresh()->video_api_key_check_status);

        $this->actingAs($this->users['admin'])->post('/admin/video-settings/test')->assertSessionHas('error');
        $this->assertSame('failed', $this->org->fresh()->video_api_key_check_status);
    }
}
