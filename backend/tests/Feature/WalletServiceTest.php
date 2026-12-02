<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\CallLedgerEntry;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LogicException;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_credit_creates_wallet_and_records_the_new_balance(): void
    {
        $organization = Organization::query()->create(['name' => 'Wallet credit org', 'status' => 'active']);
        $purchase = $this->purchaseFor($organization);

        $entry = app(WalletService::class)->credit($organization, 2500, $purchase);

        $this->assertDatabaseHas('wallets', ['organization_id' => $organization->id, 'balance_paise' => 2500]);
        $this->assertSame('credit', $entry->type);
        $this->assertSame(2500, $entry->balance_after_paise);
        $this->assertSame(PackagePurchase::class, $entry->reference_type);
        $this->assertSame($purchase->id, (int) $entry->reference_id);
    }

    public function test_debit_writes_ledger_and_can_make_the_balance_negative(): void
    {
        $organization = Organization::query()->create(['name' => 'Wallet debit org', 'status' => 'active']);
        $organization->wallet()->update(['balance_paise' => 100]);
        $call = $this->callFor($organization);

        $entry = app(WalletService::class)->debit($organization, 350, $call);

        $this->assertDatabaseHas('wallets', ['organization_id' => $organization->id, 'balance_paise' => -250]);
        $this->assertSame('debit', $entry->type);
        $this->assertSame(350, $entry->amount_paise);
        $this->assertSame(-250, $entry->balance_after_paise);
    }

    public function test_applying_the_same_reference_twice_only_changes_the_balance_once(): void
    {
        $organization = Organization::query()->create(['name' => 'Wallet idempotency org', 'status' => 'active']);
        $purchase = $this->purchaseFor($organization);
        $wallets = app(WalletService::class);

        $first = $wallets->credit($organization, 1500, $purchase);
        $second = $wallets->credit($organization, 1500, $purchase);

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseHas('wallets', ['organization_id' => $organization->id, 'balance_paise' => 1500]);
        $this->assertSame(1, WalletTransaction::query()->where('reference_type', PackagePurchase::class)->where('reference_id', $purchase->id)->count());
    }

    public function test_finance_can_filter_the_server_paginated_ledger_by_type(): void
    {
        $organization = Organization::query()->create(['name' => 'Wallet filter org', 'status' => 'active']);
        $walletService = app(WalletService::class);
        $walletService->credit($organization, 2500, $this->purchaseFor($organization));
        $walletService->debit($organization, 150, $this->callFor($organization));
        $finance = User::factory()->create();
        $finance->assignRole('Finance');

        $this->actingAs($finance)->getJson('/api/organizations/'.$organization->id.'/wallet/transactions?type=credit&per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'credit')
            ->assertJsonPath('meta.per_page', 1);
    }

    public function test_wallet_ledger_rows_reject_model_updates_and_deletes(): void
    {
        $organization = Organization::query()->create(['name' => 'Wallet immutable org', 'status' => 'active']);
        $entry = app(WalletService::class)->credit($organization, 2500, $this->purchaseFor($organization));

        try {
            $entry->description = 'Edited entry';
            $entry->save();
            $this->fail('Wallet transaction updates must be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Wallet transactions are append-only.', $exception->getMessage());
        }

        try {
            $entry->delete();
            $this->fail('Wallet transaction deletes must be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Wallet transactions are append-only.', $exception->getMessage());
        }
    }

    public function test_support_can_read_balance_but_cannot_read_the_wallet_ledger(): void
    {
        $organization = Organization::query()->create(['name' => 'Support wallet org', 'status' => 'active']);
        $organization->wallet()->update(['balance_paise' => 7200]);
        $support = User::factory()->create();
        $support->assignRole('Support');

        $this->actingAs($support)->getJson('/api/organizations/'.$organization->id.'/wallet')
            ->assertOk()->assertJsonPath('data.balance_paise', 7200);
        $this->actingAs($support)->getJson('/api/organizations/'.$organization->id.'/wallet/transactions')
            ->assertForbidden();
    }

    public function test_demo_seeder_keeps_wallet_balances_and_running_ledger_rows_reconciled(): void
    {
        $this->seed(DemoDataSeeder::class);
        $organizations = Organization::query()->where('name', 'like', 'Demo Organization %')->with('wallet')->get();
        $wallets = Wallet::query()->with(['transactions' => fn ($query) => $query->orderBy('created_at')->orderBy('id')])->get();

        $this->assertSame(50, $organizations->count());
        $this->assertSame(20000, CallLedgerEntry::query()->where('call_reference', 'like', 'demo-seed-call-%')->count());

        foreach ($wallets as $wallet) {
            $runningBalance = 0;
            foreach ($wallet->transactions as $transaction) {
                $runningBalance += $transaction->type === 'credit' ? $transaction->amount_paise : -$transaction->amount_paise;
                $this->assertSame($runningBalance, $transaction->balance_after_paise, 'Ledger balance mismatch at transaction '.$transaction->id);
            }

            $credits = (int) $wallet->transactions->where('type', 'credit')->sum('amount_paise');
            $debits = (int) $wallet->transactions->where('type', 'debit')->sum('amount_paise');
            $this->assertSame($credits - $debits, $wallet->balance_paise);
        }
    }

    private function purchaseFor(Organization $organization): PackagePurchase
    {
        $package = Package::query()->create([
            'name' => 'Wallet test package', 'price_paise' => 500, 'credit_paise' => 2500, 'is_active' => true,
        ]);

        return PackagePurchase::query()->create([
            'organization_id' => $organization->id,
            'organization_name' => $organization->name,
            'package_id' => $package->id,
            'package_name' => $package->name,
            'amount_paise' => 500,
            'credit_paise' => 2500,
            'currency' => 'INR',
            'status' => 'pending',
            'gateway' => 'stripe',
            'idempotency_key' => 'wallet-test:'.$organization->id,
        ]);
    }

    private function callFor(Organization $organization): CallLedgerEntry
    {
        $agent = Agent::query()->create([
            'organization_id' => $organization->id, 'name' => 'Wallet test agent', 'status' => 'active',
            'direction' => 'outbound', 'channel' => 'web',
        ]);

        return CallLedgerEntry::query()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'call_reference' => 'wallet-test-call-'.$organization->id,
            'direction' => 'outbound',
            'status' => 'answered',
            'started_at' => now(),
            'duration_seconds' => 60,
            'cost_paise' => 100,
            'revenue_paise' => 150,
            'currency' => 'INR',
        ]);
    }
}
