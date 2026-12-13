<?php

namespace App\Jobs;

use App\Models\CallLedgerEntry;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Services\Campaigns\FakeDialer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class RunCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $campaignId) {}

    public function handle(FakeDialer $dialer): void
    {
        $claim = DB::transaction(function (): array {
            $campaign = Campaign::query()->lockForUpdate()->find($this->campaignId);
            if (! $campaign || $campaign->status !== 'running') {
                return ['state' => 'inactive'];
            }

            Organization::query()->whereKey($campaign->organization_id)->lockForUpdate()->firstOrFail();
            $activeCount = CampaignContact::query()->whereIn('status', ['dialing', 'in_progress'])
                ->whereHas('campaign', fn ($query) => $query->where('organization_id', $campaign->organization_id))
                ->count();
            if ($activeCount >= config('campaigns.organization_concurrency_limit')) {
                return ['state' => 'at_capacity'];
            }

            $contact = $campaign->contacts()->where('status', 'pending')->orderBy('id')->lockForUpdate()->first();
            if (! $contact) {
                $inFlight = $campaign->contacts()->whereIn('status', ['dialing', 'in_progress'])->exists();
                if (! $inFlight) {
                    $campaign->forceFill(['status' => 'completed', 'finished_at' => now()])->save();
                }

                return ['state' => 'empty'];
            }

            $contact->forceFill([
                'status' => 'dialing',
                'attempts' => $contact->attempts + 1,
                'last_attempt_at' => now(),
                'last_error' => null,
            ])->save();

            return ['state' => 'claimed', 'contact_id' => $contact->id, 'attempts' => $contact->attempts,
                'organization_id' => $campaign->organization_id, 'agent_id' => $campaign->agent_id];
        }, attempts: 3);

        if ($claim['state'] === 'at_capacity') {
            self::dispatch($this->campaignId)->delay(now()->addSeconds(2));

            return;
        }
        if ($claim['state'] !== 'claimed') {
            return;
        }

        $contact = CampaignContact::query()->findOrFail($claim['contact_id']);
        $outcome = $dialer->outcome();
        $duration = $outcome === 'answered' ? $dialer->durationSeconds() : 0;
        $recorded = DB::transaction(function () use ($claim, $contact, $outcome, $duration): bool {
            $locked = CampaignContact::query()->lockForUpdate()->find($contact->id);
            if (! $locked || $locked->status !== 'dialing') {
                return false;
            }

            $nextStatus = $outcome === 'answered' ? 'in_progress' : $outcome;
            $locked->forceFill(['status' => $nextStatus, 'duration_seconds' => $duration, 'updated_at' => now()])->save();
            CallLedgerEntry::query()->firstOrCreate(
                ['call_reference' => $this->callReference($contact->id, $claim['attempts'])],
                [
                    'organization_id' => $claim['organization_id'],
                    'agent_id' => $claim['agent_id'],
                    'direction' => 'outbound',
                    'status' => $nextStatus,
                    'started_at' => $locked->last_attempt_at,
                    'duration_seconds' => $duration,
                    'cost_paise' => 0,
                    'revenue_paise' => 0,
                    'currency' => 'INR',
                ],
            );

            return true;
        }, attempts: 3);

        if (! $recorded) {
            return;
        }

        if ($outcome === 'answered') {
            CompleteCampaignContactJob::dispatch($contact->id)->delay(now()->addSeconds(3));
            self::dispatch($this->campaignId);

            return;
        }

        self::dispatch($this->campaignId);
    }

    private function callReference(int $contactId, int $attempt): string
    {
        return 'campaign-contact-'.$contactId.'-attempt-'.$attempt;
    }
}
