<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class LeadCaptureTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    public function test_public_form_saves_lead_and_only_managers_see_it(): void
    {
        $this->setUpOrganization();
        $this->actingAs($this->users['manager'])->post('/lead-forms', ['title' => 'Gọi cứu hộ'])->assertRedirect();
        $form = LeadForm::withoutGlobalScopes()->firstOrFail();
        auth()->logout();

        $this->get("/f/{$form->code}?utm_source=facebook")->assertOk()->assertSee('value="facebook"', false);
        $data = ['name' => 'Khách Thử', 'phone' => '0900 000 000', 'source' => 'facebook'];
        $this->post("/f/{$form->code}", ['phone' => 'abc'] + $data)->assertSessionHasErrors('phone');
        $this->post("/f/{$form->code}", $data + ['website' => 'spam'])->assertRedirect();
        $this->assertSame(0, Lead::withoutGlobalScopes()->count());

        $this->post("/f/{$form->code}", $data)->assertRedirect();
        $this->assertSame(['facebook', 'new'], [Lead::withoutGlobalScopes()->firstOrFail()->source, Lead::withoutGlobalScopes()->firstOrFail()->status]);

        $this->actingAs($this->users['manager'])->get('/leads')->assertOk()->assertSee('Khách Thử');
        $this->actingAs($this->users['manager'])->get('/reports/channels')->assertOk()->assertSee('facebook');
        $this->actingAs($this->users['auditor'])->get('/leads')->assertForbidden();

        $form->update(['enabled' => false]);
        auth()->logout();
        $this->get("/f/{$form->code}")->assertNotFound();
    }
}
