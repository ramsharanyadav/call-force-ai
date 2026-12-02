<?php

namespace Tests\Feature;

use App\Models\PaymentGatewayConfig;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentGatewayConfigurationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_stripe_keys_are_encrypted_at_rest_and_only_returned_masked(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $credentials = [
            'publishable_key' => 'pk_test_123456789xyz',
            'secret_key' => 'sk_test_super_secret_value',
            'webhook_secret' => 'whsec_another_secret_value',
        ];

        $this->actingAs($admin)->putJson('/api/payments/gateway', $credentials)
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.publishable_key_masked', '••••9xyz')
            ->assertJsonMissing(['secret_key' => $credentials['secret_key']])
            ->assertJsonMissing(['webhook_secret' => $credentials['webhook_secret']]);

        $stored = DB::table('payment_gateway_configs')->where('provider', 'stripe')->first();
        $this->assertNotSame($credentials['secret_key'], $stored->secret_key);
        $this->assertNotSame($credentials['webhook_secret'], $stored->webhook_secret);
        $this->assertSame($credentials['secret_key'], PaymentGatewayConfig::query()->firstOrFail()->secret_key);

        $finance = User::factory()->create();
        $finance->assignRole('Finance');
        $this->actingAs($finance)->putJson('/api/payments/gateway', ['secret_key' => 'sk_test_not_allowed'])->assertForbidden();
        $this->actingAs($finance)->getJson('/api/payments/gateway')->assertOk()
            ->assertJsonMissing(['secret_key' => $credentials['secret_key']])
            ->assertJsonPath('data.publishable_key_masked', '••••9xyz');
    }
}
