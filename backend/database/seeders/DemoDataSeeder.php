<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\CallLedgerEntry;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoDataSeeder extends Seeder
{
    private const ORGANIZATION_COUNT = 50;
    private const AGENTS_PER_ORGANIZATION = 4;
    private const WALLET_CREDIT_COUNT = 20000;

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Demo data was skipped in production.');
            return;
        }

        $organizations = $this->seedOrganizations();
        $this->seedAgents($organizations);
        $wallets = $organizations->map(fn (Organization $organization) =>
            $organization->wallet()->firstOrCreate([], ['balance_paise' => 0, 'currency' => 'INR'])
        );

        $this->seedWalletCredits($wallets);
        $this->seedCampaignSamples($organizations);

        $this->command?->info('Demo data is ready: 50 organizations, 200 agents, and 20,000 wallet credit transactions.');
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

    private function seedWalletCredits($wallets): void
    {
        DB::transaction(function () use ($wallets): void {
            $existing = WalletTransaction::query()->where('idempotency_key', 'like', 'seed:wallet:%')->count();
            if ($existing >= self::WALLET_CREDIT_COUNT) {
                return;
            }

            $walletIds = $wallets->pluck('id')->all();
            $balances = Wallet::query()->whereIn('id', $walletIds)->pluck('balance_paise', 'id')->map(fn ($balance) => (int) $balance)->all();
            $batch = [];
            $now = now();

            for ($sequence = $existing + 1; $sequence <= self::WALLET_CREDIT_COUNT; $sequence++) {
                $walletIndex = ($sequence - 1) % count($walletIds);
                $walletId = $walletIds[$walletIndex];
                $amount = 1000 + ($sequence % 40) * 100;
                $balances[$walletId] += $amount;
                $dayInHistory = intdiv($sequence - 1, count($walletIds));
                $createdAt = $now->copy()->subDays(399 - $dayInHistory);

                $batch[] = [
                    'wallet_id' => $walletId,
                    'type' => 'credit',
                    'amount_paise' => $amount,
                    'balance_after_paise' => $balances[$walletId],
                    'reference_type' => 'demo_seed',
                    'reference_id' => $sequence,
                    'idempotency_key' => 'seed:wallet:'.$sequence,
                    'description' => 'Seeded demo wallet credit',
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];

                if (count($batch) === 500) {
                    DB::table('wallet_transactions')->insertOrIgnore($batch);
                    $batch = [];
                }
            }

            if ($batch !== []) {
                DB::table('wallet_transactions')->insertOrIgnore($batch);
            }

            foreach ($balances as $walletId => $balance) {
                Wallet::query()->whereKey($walletId)->update(['balance_paise' => $balance]);
            }
        });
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
        DB::transaction(function () use ($campaign, $agent, $contact, $cost, $revenue): void {
            $wallet = Wallet::query()->where('organization_id', $campaign->organization_id)->lockForUpdate()->firstOrFail();
            $idempotencyKey = 'campaign-contact:'.$contact->id;
            if ($wallet->balance_paise < $revenue) {
                return;
            }

            CallLedgerEntry::query()->updateOrCreate(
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
                    'currency' => $wallet->currency,
                ],
            );

            if (WalletTransaction::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                return;
            }

            $wallet->balance_paise -= $revenue;
            $wallet->save();
            WalletTransaction::query()->create([
                'wallet_id' => $wallet->id,
                'type' => 'debit',
                'amount_paise' => $revenue,
                'balance_after_paise' => $wallet->balance_paise,
                'reference_type' => CampaignContact::class,
                'reference_id' => $contact->id,
                'idempotency_key' => $idempotencyKey,
                'description' => 'Seeded demo campaign call charge',
            ]);
        });
    }
}
