<?php

namespace Tests\Feature;

use App\Models\TrackedLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class TrackedLinkTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    public function test_create_link_then_public_click_is_counted_and_redirected(): void
    {
        $this->setUpOrganization();
        $data = ['name' => 'Gọi cứu hộ', 'target_url' => 'https://example.com/lien-he?a=1#goi', 'utm_source' => 'facebook', 'utm_medium' => 'social'];

        $this->actingAs($this->users['marketer'])->post('/links', ['target_url' => 'javascript:alert(1)'] + $data)->assertSessionHasErrors('target_url');
        $this->actingAs($this->users['marketer'])->post('/links', $data)->assertRedirect();
        $this->actingAs($this->users['marketer'])->get('/links')->assertOk()->assertSee('Gọi cứu hộ');
        $link = TrackedLink::withoutGlobalScopes()->firstOrFail();
        auth()->logout();

        $this->get("/l/{$link->code}")->assertRedirect('https://example.com/lien-he?a=1&utm_source=facebook&utm_medium=social&utm_campaign=goi-cuu-ho#goi');
        $this->get("/l/{$link->code}", ['User-Agent' => 'facebookexternalhit/1.1'])->assertRedirect();
        $this->assertSame(1, TrackedLink::withoutGlobalScopes()->firstOrFail()->clicks);
        $this->get('/l/khongco')->assertNotFound();
    }
}
