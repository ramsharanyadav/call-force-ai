<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\CallLedgerEntry;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\Package;
use App\Models\PackagePurchase;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoDataSeeder extends Seeder
{
    private const ORGANIZATION_COUNT = 50;

    private const AGENTS_PER_ORGANIZATION = 4;

    private const WALLET_CREDIT_COUNT = 20000;

    private const CALL_COUNT = 20000;

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Demo data was skipped in production.');

            return;
        }

        $organizations = $this->seedOrganizations();
        $this->seedAgents($organizations);
        $wallets = $organizations->map(fn (Organization $organization) => $organization->wallet()->firstOrCreate([], ['balance_paise' => 0, 'currency' => 'INR'])
        );

        $demoPackage = Package::query()->firstOrCreate(
            ['name' => 'Demo Wallet Top-up'],
            ['description' => 'Fake seeded package purchase for ledger examples', 'price_paise' => 1000, 'credit_paise' => 1000, 'is_active' => true],
        );
        $this->seedWalletCredits($wallets, $organizations->keyBy('id'), $demoPackage);
        $this->seedCallLedgerDebits($organizations);
        $this->seedCampaignSamples($organizations);

        $this->command?->info('Demo data is ready: 50 organizations, 200 agents, 20,000 calls, and balanced wallet ledgers.');
    }

    private function seedOrganizations()
    {
        $organizations = collect();
        for ($number = 1; $number <= self::ORGANIZATION_COUNT; $number++) {
            $suffix = str_pad((string) $number, 3, '0', STR_PAD_LEFT);
            $organization = Organization::query()->firstOrCreate(
                ['name' => 'Demo Organization '.$suffix],
                [
                    'contact_email' => 'demo-org-'.$suffix.'@callforce.test',
                    'contact_phone' => '+1202555'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                    'status' => $number % 6 === 0 ? 'inactive' : 'active',
                    'sms_enabled' => $number % 2 === 0,
                    'call_transfer_enabled' => $number % 3 === 0,
                    'caller_memory_enabled' => $number % 4 === 0,
                ],
            );
            $organizations->push($organization);
        }

        return $organizations;
    }

    private function seedAgents($organizations): void
    {
        foreach ($organizations as $organization) {
            for ($number = 1; $number <= self::AGENTS_PER_ORGANIZATION; $number++) {
                $agentName = sprintf('Demo Agent %02d', $number);
                Agent::query()->firstOrCreate(
                    ['organization_id' => $organization->id, 'name' => $agentName],
                    [
                        'status' => $number === 4 && $organization->id % 5 === 0 ? 'inactive' : 'active',
                        'direction' => $number % 2 === 0 ? 'outbound' : 'inbound',
                        'channel' => $number % 2 === 0 ? 'web' : 'sip',
                        'voice' => $number % 2 === 0 ? 'alloy' : 'verse',
                        'languages' => ['English', $number % 2 === 0 ? 'Hindi' : 'Spanish'],
                        'call_transfer_enabled' => $number % 3 === 0,
                        'call_transfer_target' => $number % 3 === 0 ? '+12025550100' : null,
                    ],
                );
            }
        }
    }

    private function seedWalletCredits($wallets, $organizationsById, Package $package): void
    {
        DB::transaction(function () use ($wallets, $organizationsById, $package): void {
            $existing = WalletTransaction::query()->where('idempotency_key', 'like', 'seed:wallet:%')->count();
            if ($existing >= self::WALLET_CREDIT_COUNT) {
                return;
            }
            if ($existing > 0) {
                throw new \RuntimeException('Wallet credit seed data is incomplete; refusing to alter an append-only ledger.');
            }

            $walletIds = $wallets->pluck('id')->all();
            $balances = Wallet::query()->whereIn('id', $walletIds)->pluck('balance_paise', 'id')->map(fn ($balance) => (int) $balance)->all();
            $batch = [];
            $purchaseBatch = [];
            $nextPurchaseId = ((int) DB::table('package_purchases')->max('id')) + 1;
            $now = now();

            for ($sequence = $existing + 1; $sequence <= self::WALLET_CREDIT_COUNT; $sequence++) {
                $walletIndex = ($sequence - 1) % count($walletIds);
                $walletId = $walletIds[$walletIndex];
                $amount = 1000 + ($sequence % 40) * 100;
                $balances[$walletId] += $amount;
                $dayInHistory = intdiv($sequence - 1, count($walletIds));
                $createdAt = $now->copy()->subDays(399 - $dayInHistory);
                $purchaseId = $nextPurchaseId + ($sequence - $existing - 1);
                $organization = $organizationsById[$wallets[$walletIndex]->organization_id];

                $purchaseBatch[] = [
                    'id' => $purchaseId,
                    'organization_id' => $organization->id,
                    'organization_name' => $organization->name,
                    'package_id' => $package->id,
                    'package_name' => $package->name,
                    'amount_paise' => $amount,
                    'credit_paise' => $amount,
                    'currency' => 'INR',
                    'status' => 'paid',
                    'gateway' => 'demo_seed',
                    'gateway_reference' => 'demo_seed_purchase_'.$sequence,
                    'idempotency_key' => 'seed:purchase:'.$sequence,
                    'paid_at' => $createdAt,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];

                $batch[] = [
                    'wallet_id' => $walletId,
                    'type' => 'credit',
                    'amount_paise' => $amount,
                    'balance_after_paise' => $balances[$walletId],
                    'reference_type' => PackagePurchase::class,
                    'reference_id' => $purchaseId,
                    'idempotency_key' => 'seed:wallet:'.$sequence,
                    'description' => 'Seeded demo wallet credit',
                    'created_at' => $createdAt,
                ];

                if (count($batch) === 500) {
                    DB::table('package_purchases')->insert($purchaseBatch);
                    DB::table('wallet_transactions')->insert($batch);
                    $batch = [];
                    $purchaseBatch = [];
                }
            }

            if ($batch !== []) {
                DB::table('package_purchases')->insert($purchaseBatch);
                DB::table('wallet_transactions')->insert($batch);
            }

            foreach ($balances as $walletId => $balance) {
                Wallet::query()->whereKey($walletId)->update(['balance_paise' => $balance]);
            }
        });
    }

    private function seedCallLedgerDebits($organizations): void
    {
        DB::transaction(function () use ($organizations): void {
            $existing = DB::table('call_ledger_entries')->where('call_reference', 'like', 'demo-seed-call-%')->count();
            if ($existing === self::CALL_COUNT) {
                return;
            }
            if ($existing > 0) {
                throw new \RuntimeException('Demo call seed data is incomplete; refusing to alter the append-only wallet ledger.');
            }

            $organizationIds = $organizations->pluck('id')->all();
            $wallets = Wallet::query()->whereIn('organization_id', $organizationIds)->get()->keyBy('organization_id');
            $balances = $wallets->mapWithKeys(fn (Wallet $wallet): array => [$wallet->organization_id => (int) $wallet->balance_paise])->all();
            $agentsByOrganization = Agent::query()->whereIn('organization_id', $organizationIds)->orderBy('id')->get()
                ->groupBy('organization_id')->map(fn ($agents) => $agents->values());
            $nextCallId = ((int) DB::table('call_ledger_entries')->max('id')) + 1;
            $now = now();
            $callBatch = [];
            $transactionBatch = [];

            for ($sequence = 1; $sequence <= self::CALL_COUNT; $sequence++) {
                $organization = $organizations[($sequence - 1) % count($organizationIds)];
                $organizationId = (int) $organization->id;
                $agents = $agentsByOrganization->get($organizationId);
                $agent = $agents[intdiv($sequence - 1, count($organizationIds)) % $agents->count()];
                $callId = $nextCallId + $sequence - 1;
                $duration = 20 + (($sequence * 17) % 240);
                $minutes = max(1, intdiv($duration + 59, 60));
                $cost = $minutes * (int) config('campaigns.cost_per_minute_paise');
                $revenue = max(1, $minutes * (int) config('campaigns.revenue_per_minute_paise'));
                $walletId = (int) $wallets[$organizationId]->id;
                $balances[$organizationId] -= $revenue;
                $startedAt = $now->copy()->subDays(399 - intdiv($sequence - 1, count($organizationIds)));

                $callBatch[] = [
                    'id' => $callId,
                    'organization_id' => $organizationId,
                    'agent_id' => $agent->id,
                    'call_reference' => sprintf('demo-seed-call-%05d', $sequence),
                    'direction' => $agent->direction,
                    'status' => 'answered',
                    'started_at' => $startedAt,
                    'duration_seconds' => $duration,
                    'cost_paise' => $cost,
                    'revenue_paise' => $revenue,
                    'currency' => $wallets[$organizationId]->currency,
                    'created_at' => $startedAt,
                    'updated_at' => $startedAt,
                ];
                $transactionBatch[] = [
                    'wallet_id' => $walletId,
                    'type' => 'debit',
                    'amount_paise' => $revenue,
                    'balance_after_paise' => $balances[$organizationId],
                    'reference_type' => CallLedgerEntry::class,
                    'reference_id' => $callId,
                    'idempotency_key' => 'seed:call:'.$callId,
                    'description' => 'Seeded demo call charge',
                    'created_at' => $now,
                ];

                if (count($callBatch) === 500) {
                    DB::table('call_ledger_entries')->insert($callBatch);
                    DB::table('wallet_transactions')->insert($transactionBatch);
                    $callBatch = [];
                    $transactionBatch = [];
                }
            }

            if ($callBatch !== []) {
                DB::table('call_ledger_entries')->insert($callBatch);
                DB::table('wallet_transactions')->insert($transactionBatch);
            }

            foreach ($balances as $organizationId => $balance) {
                Wallet::query()->where('organization_id', $organizationId)->update(['balance_paise' => $balance]);
            }
        }, attempts: 3);
    }

    private function seedCampaignSamples($organizations): void
    {
        $organization = $organizations->first();
        $agent = Agent::query()->where('organization_id', $organization->id)
            ->where('status', 'active')->where('direction', 'outbound')->orderBy('id')->firstOrFail();
        $startedAt = now()->startOfMonth()->min(now());

        $completed = Campaign::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'name' => 'Demo Completed Campaign'],
            ['agent_id' => $agent->id, 'status' => 'completed', 'started_at' => $startedAt, 'finished_at' => now()->subDay()],
        );
        $completed->forceFill(['status' => 'completed', 'started_at' => $startedAt, 'finished_at' => now()])->save();
        for ($number = 1; $number <= 12; $number++) {
            $duration = 35 + ($number * 17);
            $minutes = max(1, intdiv($duration + 59, 60));
            $cost = $minutes * config('campaigns.cost_per_minute_paise');
            $revenue = $minutes * config('campaigns.revenue_per_minute_paise');
            $attemptedAt = $startedAt->copy()->addMinutes($number * 3);
            $contact = $completed->contacts()->firstOrCreate(
                ['phone_e164' => '+1202555'.str_pad((string) (1000 + $number), 4, '0', STR_PAD_LEFT)],
                [
                    'name' => 'Demo Contact '.$number,
                    'status' => 'ended',
                    'attempts' => 1,
                    'duration_seconds' => $duration,
                    'cost_paise' => $cost,
                    'revenue_paise' => $revenue,
                    'last_attempt_at' => $attemptedAt,
                ],
            );
            $contact->forceFill([
                'name' => 'Demo Contact '.$number,
                'status' => 'ended',
                'attempts' => 1,
                'duration_seconds' => $duration,
                'cost_paise' => $cost,
                'revenue_paise' => $revenue,
                'last_attempt_at' => $attemptedAt,
            ])->save();

            if ($contact->status === 'ended') {
                $this->seedCompletedCall($completed, $agent, $contact, $cost, $revenue);
            }
        }

        $stopped = Campaign::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'name' => 'Demo Stopped Campaign'],
            ['agent_id' => $agent->id, 'status' => 'stopped', 'started_at' => $startedAt, 'finished_at' => now()->subDay()],
        );
        for ($number = 1; $number <= 8; $number++) {
            $stopped->contacts()->firstOrCreate(
                ['phone_e164' => '+1202556'.str_pad((string) (1000 + $number), 4, '0', STR_PAD_LEFT)],
                ['name' => 'Cancelled Demo Contact '.$number, 'status' => 'cancelled'],
            );
        }

        $draft = Campaign::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'name' => 'Demo Draft Campaign'],
            ['agent_id' => $agent->id, 'status' => 'draft'],
        );
        for ($number = 1; $number <= 10; $number++) {
            $draft->contacts()->firstOrCreate(
                ['phone_e164' => '+1202557'.str_pad((string) (1000 + $number), 4, '0', STR_PAD_LEFT)],
                ['name' => 'Pending Demo Contact '.$number, 'status' => 'pending'],
            );
        }
    }

    private function seedCompletedCall(Campaign $campaign, Agent $agent, CampaignContact $contact, int $cost, int $revenue): void
    {
        $call = CallLedgerEntry::query()->firstOrCreate(
            ['call_reference' => 'campaign-contact-'.$contact->id],
            [
                'organization_id' => $campaign->organization_id,
                'agent_id' => $agent->id,
                'direction' => 'outbound',
                'status' => 'answered',
                'started_at' => $contact->last_attempt_at,
                'duration_seconds' => $contact->duration_seconds,
                'cost_paise' => $cost,
                'revenue_paise' => $revenue,
                'currency' => 'INR',
            ],
        );

        app(WalletService::class)->debit(
            $campaign->organization()->firstOrFail(),
            $revenue,
            $call,
            'Seeded demo campaign call charge',
        );
    }
}
