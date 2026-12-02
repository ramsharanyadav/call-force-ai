<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PaymentCheckoutMinimumTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_checkout_explains_stripes_minimum_instead_of_returning_a_provider_error(): void
    {
        $organization = Organization::query()->create(['name' => 'Small checkout org', 'status' => 'active']);
        $package = Package::query()->create([
            'name' => 'Too small', 'price_paise' => 10, 'credit_paise' => 985, 'is_active' => true,
        ]);
        $finance = User::factory()->create();
        $finance->assignRole('Finance');

        $this->actingAs($finance)->postJson('/api/payments/checkout', [
            'organization_id' => $organization->id,
            'package_id' => $package->id,
            'idempotency_key' => 'small-test-checkout',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Stripe requires a minimum INR package price of 50 paise (₹0.50). Edit the package price and retry.');

        $this->assertDatabaseMissing('package_purchases', ['organization_id' => $organization->id]);
    }
}
