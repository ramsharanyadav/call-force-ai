<?php
namespace Tests\Feature;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
class AdminAuthorizationTest extends TestCase
{
    use DatabaseTransactions;
    protected function setUp():void { parent::setUp(); $this->seed(RolePermissionSeeder::class); }
    public function test_super_admin_can_view_admin_users():void
    {
        $user=User::factory()->create();$user->assignRole('Super Admin');
        $this->actingAs($user)->getJson('/api/admin-users')->assertOk();
    }
    public function test_finance_and_support_cannot_view_admin_users():void
    {
        foreach(['Finance','Support'] as $role) {
            $user=User::factory()->create();$user->assignRole($role);
            $this->actingAs($user)->getJson('/api/admin-users')->assertForbidden();
        }
    }
    public function test_authentication_routes_require_a_token():void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/auth/logout')->assertUnauthorized();
    }
}
