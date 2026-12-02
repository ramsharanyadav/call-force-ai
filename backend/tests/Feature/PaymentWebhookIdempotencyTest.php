<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewayConfig;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentWebhookIdempotencyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_replaying_a_stripe_event_credits_the_wallet_once(): void
    {
        PaymentGatewayConfig::query()->updateOrCreate(
            ['provider' => 'stripe'],
            ['webhook_secret' => 'whsec_test'],
        );
        $organization = Organization::query()->create(['name' => 'Webhook Org', 'status' => 'active']);
        $package = Package::query()->create([
            'name' => 'Test credits', 'price_paise' => 5000, 'credit_paise' => 6500, 'is_active' => true,
        ]);
        $purchase = PackagePurchase::query()->create([
            'organization_id' => $organization->id,
            'organization_name' => $organization->name,
            'package_id' => $package->id,
            'package_name' => $package->name,
            'amount_paise' => 5000,
            'credit_paise' => 6500,
            'currency' => 'INR',
            'status' => 'pending',
            'gateway' => 'stripe',
            'gateway_reference' => 'cs_test_123',
            'idempotency_key' => 'org-'.$organization->id.':test-key',
        ]);

        $payload = json_encode([
            'id' => 'evt_test_123',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_test_123',
                'client_reference_id' => (string) $purchase->id,
                'metadata' => ['purchase_id' => (string) $purchase->id],
                'payment_status' => 'paid',
                'amount_total' => 5000,
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');
        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
        ];

        $this->call('POST', '/api/payments/webhook', [], [], [], $server, $payload)->assertOk();
        $this->call('POST', '/api/payments/webhook', [], [], [], $server, $payload)->assertOk();

        $this->assertDatabaseHas('wallets', ['organization_id' => $organization->id, 'balance_paise' => 6500]);
        $this->assertSame(1, DB::table('wallet_transactions')->where('idempotency_key', 'purchase:'.$purchase->id)->count());
        $this->assertDatabaseHas('package_purchases', ['id' => $purchase->id, 'status' => 'paid']);
    }
}
