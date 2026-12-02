<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PaymentReturnHistoryTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_purchase_history_can_load_only_the_purchase_from_stripe_return_url(): void
    {
        $organization = Organization::query()->create(['name' => 'Return Org', 'status' => 'active']);
        $package = Package::query()->create([
            'name' => 'Return credits', 'price_paise' => 5000, 'credit_paise' => 5000, 'is_active' => true,
        ]);
        $purchase = PackagePurchase::query()->create([
            'organization_id' => $organization->id,
            'organization_name' => $organization->name,
            'package_id' => $package->id,
            'package_name' => $package->name,
            'amount_paise' => 5000,
            'credit_paise' => 5000,
            'currency' => 'INR',
            'status' => 'pending',
            'gateway' => 'stripe',
            'idempotency_key' => 'return-test-purchase',
        ]);
        $otherPurchase = PackagePurchase::query()->create([
            'organization_id' => $organization->id,
            'organization_name' => $organization->name,
            'package_id' => $package->id,
            'package_name' => $package->name,
            'amount_paise' => 5000,
            'credit_paise' => 5000,
            'currency' => 'INR',
            'status' => 'paid',
            'gateway' => 'stripe',
            'idempotency_key' => 'return-test-other-purchase',
        ]);
        $staff = User::factory()->create();
        $staff->assignRole('Finance');

        $this->actingAs($staff)->getJson('/api/package-purchases?purchase_id='.$purchase->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $purchase->id)
            ->assertJsonPath('data.0.status', 'pending');

        $this->assertNotSame($purchase->id, $otherPurchase->id);
    }
}
