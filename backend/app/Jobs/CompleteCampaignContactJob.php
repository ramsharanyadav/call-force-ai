<?php

namespace App\Jobs;

use App\Models\CallLedgerEntry;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class CompleteCampaignContactJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $contactId) {}

    public function handle(): void
    {
        $campaignId = DB::transaction(function (): ?int {
            $existing = CampaignContact::query()->find($this->contactId);
            if (! $existing) {
                return null;
            }
            $campaign = Campaign::query()->lockForUpdate()->findOrFail($existing->campaign_id);
            $contact = CampaignContact::query()->lockForUpdate()->find($this->contactId);
            if (! $contact || $contact->status !== 'in_progress') {
                return null;
            }
            if ($campaign->status === 'stopped') {
                $contact->forceFill(['status' => 'cancelled'])->save();
                CallLedgerEntry::query()->where('call_reference', 'campaign-contact-'.$contact->id.'-attempt-'.$contact->attempts)
                    ->update(['status' => 'cancelled']);
                return $campaign->id;
            }

            $wallet = Wallet::query()->where('organization_id', $campaign->organization_id)->lockForUpdate()->first();
            $minutes = max(1, intdiv($contact->duration_seconds + 59, 60));
            $cost = $minutes * config('campaigns.cost_per_minute_paise');
            $revenue = $minutes * config('campaigns.revenue_per_minute_paise');

            if (! $wallet || $wallet->balance_paise < $revenue) {
                $contact->forceFill(['status' => 'failed', 'last_error' => 'Insufficient wallet balance'])->save();
                CallLedgerEntry::query()->where('call_reference', 'campaign-contact-'.$contact->id.'-attempt-'.$contact->attempts)
                    ->update(['status' => 'failed']);
                $this->finishIfComplete($campaign);
                return $campaign->id;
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
                'idempotency_key' => 'campaign-contact:'.$contact->id,
                'description' => 'Call charge for '.$contact->phone_e164,
            ]);

            CallLedgerEntry::query()->updateOrCreate(
                ['call_reference' => 'campaign-contact-'.$contact->id.'-attempt-'.$contact->attempts],
                [
                    'organization_id' => $campaign->organization_id,
                    'agent_id' => $campaign->agent_id,
                    'direction' => 'outbound',
                    'status' => 'answered',
                    'started_at' => $contact->last_attempt_at,
                    'duration_seconds' => $contact->duration_seconds,
                    'cost_paise' => $cost,
                    'revenue_paise' => $revenue,
                    'currency' => $wallet->currency,
                ],
            );

            $contact->forceFill(['status' => 'ended', 'cost_paise' => $cost, 'revenue_paise' => $revenue, 'last_error' => null])->save();
            $this->finishIfComplete($campaign);

            return $campaign->id;
        }, attempts: 3);

        if ($campaignId) {
            RunCampaignJob::dispatch($campaignId);
        }
    }

    private function finishIfComplete(Campaign $campaign): void
    {
        $hasWork = $campaign->contacts()->whereIn('status', ['pending', 'dialing', 'in_progress'])->exists();
        if (! $hasWork && $campaign->status === 'running') {
            $campaign->forceFill(['status' => 'completed', 'finished_at' => now()])->save();
        }
    }
}
