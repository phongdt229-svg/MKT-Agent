<?php

namespace Tests\Concerns;

use App\Models\Agent;
use App\Models\AiProvider;
use App\Models\Campaign;
use App\Models\Organization;
use App\Models\User;

trait SetsUpOrganization
{
    protected Organization $org;

    protected AiProvider $mockProvider;

    /** @var array<string, User> */
    protected array $users = [];

    protected function setUpOrganization(): void
    {
        $this->org = Organization::create(['name' => 'Org Test']);
        foreach (['admin', 'manager', 'team_leader', 'marketer', 'reviewer', 'auditor'] as $role) {
            $this->users[$role] = User::factory()->create(['organization_id' => $this->org->id, 'role' => $role]);
        }

        $this->mockProvider = AiProvider::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'name' => 'Mock', 'type' => 'mock', 'default_model' => 'mock', 'enabled' => true,
        ]);

        foreach (['ai_manager' => 'AI Manager', 'research_analyst' => 'Research', 'seo_specialist' => 'SEO', 'content_writer' => 'Writer'] as $code => $name) {
            Agent::withoutGlobalScopes()->create([
                'organization_id' => $this->org->id, 'code' => $code, 'name' => $name, 'role' => $name,
                'provider_id' => $this->mockProvider->id, 'enabled' => true,
            ]);
        }
    }

    protected function campaign(array $attrs = []): Campaign
    {
        return Campaign::withoutGlobalScopes()->create($attrs + [
            'organization_id' => $this->org->id, 'name' => 'Campaign A', 'status' => 'active',
        ]);
    }
}
