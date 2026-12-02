<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewayConfig;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentCheckoutStatusTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        PaymentGatewayConfig::query()->updateOrCreate(
            ['provider' => 'stripe'],
            ['secret_key' => 'sk_test_return_verification', 'publishable_key' => null, 'webhook_secret' => null],
        );
    }

    public function test_stripe_return_verification_credits_paid_session_once_without_webhook_secret(): void
    {
        $purchase = $this->purchase();
        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_test_return' => Http::response($this->stripeSession($purchase, 'complete', 'paid'), 200)]);
        $finance = User::factory()->create();
        $finance->assignRole('Finance');

        $this->actingAs($finance)->getJson('/api/payments/gateway')
            ->assertOk()->assertJsonPath('data.configured', true)->assertJsonPath('data.webhook_configured', false);

        $this->actingAs($finance)->getJson('/api/payments/checkout-status?purchase_id='.$purchase->id)
            ->assertOk()->assertJsonPath('data.status', 'paid');
        $this->actingAs($finance)->getJson('/api/payments/checkout-status?purchase_id='.$purchase->id)
            ->assertOk()->assertJsonPath('data.status', 'paid');

        $this->assertDatabaseHas('wallets', ['organization_id' => $purchase->organization_id, 'balance_paise' => 6500]);
        $this->assertSame(1, DB::table('wallet_transactions')->where('idempotency_key', 'purchase:'.$purchase->id)->count());
        Http::assertSentCount(1);
    }

    public function test_open_stripe_session_keeps_purchase_pending_without_crediting_wallet(): void
    {
        $purchase = $this->purchase();
        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_test_return' => Http::response($this->stripeSession($purchase, 'open', 'unpaid'), 200)]);
        $finance = User::factory()->create();
        $finance->assignRole('Finance');

        $this->actingAs($finance)->getJson('/api/payments/checkout-status?purchase_id='.$purchase->id)
            ->assertOk()->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('wallets', ['organization_id' => $purchase->organization_id, 'balance_paise' => 0]);
        $this->assertDatabaseMissing('wallet_transactions', ['reference_type' => PackagePurchase::class, 'reference_id' => $purchase->id]);
    }

    private function purchase(): PackagePurchase
    {
        $organization = Organization::query()->create(['name' => 'Return verification org', 'status' => 'active']);
        $package = Package::query()->create([
            'name' => 'Return verification credits', 'price_paise' => 5000, 'credit_paise' => 6500, 'is_active' => true,
        ]);

        return PackagePurchase::query()->create([
            'organization_id' => $organization->id,
            'organization_name' => $organization->name,
            'package_id' => $package->id,
            'package_name' => $package->name,
            'amount_paise' => 5000,
            'credit_paise' => 6500,
            'currency' => 'INR',
            'status' => 'pending',
            'gateway' => 'stripe',
            'gateway_reference' => 'cs_test_return',
            'idempotency_key' => 'status-check-'.$organization->id,
        ]);
    }

    private function stripeSession(PackagePurchase $purchase, string $status, string $paymentStatus): array
    {
        return [
            'id' => 'cs_test_return',
            'status' => $status,
            'payment_status' => $paymentStatus,
            'amount_total' => $purchase->amount_paise,
            'currency' => strtolower($purchase->currency),
            'client_reference_id' => (string) $purchase->id,
            'metadata' => [
                'purchase_id' => (string) $purchase->id,
                'organization_id' => (string) $purchase->organization_id,
            ],
        ];
    }
}
