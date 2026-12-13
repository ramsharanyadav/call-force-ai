<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AgentAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_support_can_create_agents_but_finance_cannot(): void
    {
        $organization = Organization::create(['name' => 'Agent Test Org']);
        $support = User::factory()->create();
        $support->assignRole('Support');
        $this->actingAs($support)->postJson('/api/agents', [
            'organization_id' => $organization->id, 'name' => 'Support Agent', 'phone_number' => '+14155550123',
            'direction' => 'inbound', 'channel' => 'web', 'languages' => ['English'],
        ])->assertCreated()->assertJsonPath('data.name', 'Support Agent')->assertJsonPath('data.phone_number', '+14155550123');
        $finance = User::factory()->create();
        $finance->assignRole('Finance');
        $this->actingAs($finance)->postJson('/api/agents', [
            'organization_id' => $organization->id, 'name' => 'Blocked Agent', 'direction' => 'outbound', 'channel' => 'sip',
        ])->assertForbidden();
    }
}
