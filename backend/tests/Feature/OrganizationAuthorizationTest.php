<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OrganizationAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_support_can_read_organizations_without_finance_data(): void
    {
        $org = Organization::create(['name' => 'Support Org', 'status' => 'active']);
        $org->wallet()->update(['balance_paise' => 5400]);
        $user = User::factory()->create();
        $user->assignRole('Support');
        $this->actingAs($user)->getJson('/api/organizations/'.$org->id)->assertOk()->assertJsonPath('data.name', 'Support Org')->assertJsonPath('data.wallet.balance_paise', 5400)->assertJsonMissingPath('data.wallet.transactions');
    }

    public function test_finance_can_read_wallet_data_but_cannot_edit_organizations(): void
    {
        $org = Organization::create(['name' => 'Finance Org', 'status' => 'active']);
        $org->wallet()->update(['balance_paise' => 5400]);
        $user = User::factory()->create();
        $user->assignRole('Finance');
        $this->actingAs($user)->getJson('/api/organizations/'.$org->id)->assertOk()->assertJsonPath('data.wallet.balance_paise', 5400);
        $this->actingAs($user)->patchJson('/api/organizations/'.$org->id, ['name' => 'Changed'])->assertForbidden();
    }

    public function test_super_admin_can_create_organization_and_wallet(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->actingAs($user)->postJson('/api/organizations', ['name' => 'New Org', 'contact_email' => 'ops@example.test'])
            ->assertCreated()->assertJsonPath('data.wallet.balance_paise', 0);
        $this->assertDatabaseHas('organizations', ['name' => 'New Org']);
    }
}
