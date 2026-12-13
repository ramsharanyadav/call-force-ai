<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_super_admin_can_view_admin_users(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->actingAs($user)->getJson('/api/admin-users')->assertOk();
    }

    public function test_finance_and_support_cannot_view_admin_users(): void
    {
        foreach (['Finance', 'Support'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user)->getJson('/api/admin-users')->assertForbidden();
        }
    }

    public function test_authentication_routes_require_a_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/auth/logout')->assertUnauthorized();
    }

    public function test_staff_user_creation_only_allows_finance_or_support_and_custom_permissions(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $this->actingAs($admin)->getJson('/api/admin-users/options')
            ->assertOk()->assertJsonPath('data.roles', ['Finance', 'Support'])
            ->assertJsonMissing(['roles' => ['Super Admin']]);

        $payload = ['name' => 'Finance Operator', 'email' => 'finance-operator@example.test',
            'password' => 'Safe-Password-123', 'password_confirmation' => 'Safe-Password-123',
            'role' => 'Finance', 'permissions' => ['agents.manage']];
        $this->postJson('/api/admin-users', $payload)->assertCreated()
            ->assertJsonPath('data.roles.0', 'Finance')
            ->assertJsonPath('data.direct_permissions.0', 'agents.manage');

        $payload['email'] = 'forbidden-admin@example.test';
        $payload['role'] = 'Super Admin';
        $this->postJson('/api/admin-users', $payload)->assertUnprocessable()->assertJsonValidationErrors('role');

        $payload['email'] = 'forbidden-permission@example.test';
        $payload['role'] = 'Support';
        $payload['permissions'] = ['admins.manage'];
        $this->postJson('/api/admin-users', $payload)->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
    }
}
