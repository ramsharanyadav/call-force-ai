<?php

namespace App\Jobs;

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

            return ['state' => 'claimed', 'contact_id' => $contact->id];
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
        if ($outcome === 'answered') {
            $updated = CampaignContact::query()->whereKey($contact->id)->where('status', 'dialing')->update([
                'status' => 'in_progress',
                'duration_seconds' => $dialer->durationSeconds(),
                'updated_at' => now(),
            ]);
            if ($updated) {
                CompleteCampaignContactJob::dispatch($contact->id)->delay(now()->addSeconds(3));
                self::dispatch($this->campaignId);
            }
            return;
        }

        CampaignContact::query()->whereKey($contact->id)->where('status', 'dialing')->update([
            'status' => $outcome,
            'updated_at' => now(),
        ]);
        self::dispatch($this->campaignId);
    }
}
