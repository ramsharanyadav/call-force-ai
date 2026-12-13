<?php

namespace App\Services\Campaigns;

use App\Jobs\RunCampaignJob;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CampaignService
{
    public function __construct(private readonly ContactFileReader $reader) {}

    public function createFromUpload(array $data): array
    {
        $organization = Organization::query()->findOrFail($data['organization_id']);
        $agent = Agent::query()->findOrFail($data['agent_id']);
        if ($organization->status !== 'active' || $agent->organization_id !== $organization->id || $agent->status !== 'active' || $agent->direction !== 'outbound') {
            throw ValidationException::withMessages(['agent_id' => 'Choose an active outbound agent that belongs to the selected active organization.']);
        }

        $rows = $this->reader->read($data['file']);
        $seen = [];
        $valid = [];
        $invalidCount = 0;
        $duplicateCount = 0;
        foreach ($rows as $row) {
            $phone = $row['phone'];
            if (! preg_match('/^\+[1-9][0-9]{1,14}$/', $phone)) {
                $invalidCount++;

                continue;
            }
            if (isset($seen[$phone])) {
                $duplicateCount++;

                continue;
            }
            $seen[$phone] = true;
            $valid[] = $row;
        }

        $phoneNumbers = array_keys($seen);
        $blocked = CampaignContact::query()->whereIn('phone_e164', $phoneNumbers)
            ->whereHas('campaign', fn ($query) => $query
                ->where('organization_id', $organization->id)
                ->whereIn('status', ['running', 'paused']))
            ->pluck('phone_e164')->all();
        $blockedSet = array_fill_keys($blocked, true);
        $valid = array_values(array_filter($valid, fn ($row) => ! isset($blockedSet[$row['phone']])));
        $blockedCount = count($blockedSet);
        if ($valid === []) {
            throw ValidationException::withMessages(['file' => 'No valid, unique, available phone numbers were found in this upload.']);
        }

        $campaign = DB::transaction(function () use ($data, $organization, $agent, $valid): Campaign {
            $campaign = Campaign::query()->create([
                'organization_id' => $organization->id,
                'agent_id' => $agent->id,
                'name' => $data['name'],
                'outbound_number' => $data['outbound_number'],
                'status' => 'draft',
            ]);

            foreach (array_chunk($valid, 500) as $batch) {
                $campaign->contacts()->createMany(array_map(fn ($row) => [
                    'name' => $row['name'],
                    'context' => $row['context'],
                    'custom_fields' => $row['custom_fields'],
                    'phone_e164' => $row['phone'],
                    'status' => 'pending',
                ], $batch));
            }

            return $campaign;
        });

        return [
            'campaign' => $campaign->load('organization:id,name', 'agent:id,name')->loadCount('contacts'),
            'import' => ['accepted' => count($valid), 'invalid' => $invalidCount, 'duplicates' => $duplicateCount, 'blocked_active_campaign' => $blockedCount],
        ];
    }

    public function start(Campaign $campaign): Campaign
    {
        DB::transaction(function () use ($campaign): void {
            $locked = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if (! in_array($locked->status, ['draft', 'paused'], true)) {
                throw ValidationException::withMessages(['status' => 'Only draft or paused campaigns can be started or resumed.']);
            }

            $agent = Agent::query()->whereKey($locked->agent_id)->lockForUpdate()->firstOrFail();
            if ($agent->status !== 'active' || $agent->direction !== 'outbound') {
                throw ValidationException::withMessages(['agent_id' => 'The campaign agent must be active and outbound.']);
            }
            $organization = Organization::query()->whereKey($locked->organization_id)->lockForUpdate()->firstOrFail();
            if ($organization->status !== 'active') {
                throw ValidationException::withMessages(['organization_id' => 'The campaign organization must be active.']);
            }

            $agentIsBusy = Campaign::query()->where('agent_id', $locked->agent_id)
                ->where('id', '!=', $locked->id)->whereIn('status', ['running', 'paused'])->exists();
            if ($agentIsBusy) {
                throw ValidationException::withMessages(['agent_id' => 'This agent already has an active campaign.']);
            }

            $hasPhoneConflict = DB::table('campaign_contacts as candidate')
                ->where('candidate.campaign_id', $locked->id)
                ->whereExists(function ($query) use ($locked): void {
                    $query->selectRaw('1')->from('campaign_contacts as active_contact')
                        ->join('campaigns as active_campaign', 'active_campaign.id', '=', 'active_contact.campaign_id')
                        ->whereColumn('active_contact.phone_e164', 'candidate.phone_e164')
                        ->where('active_campaign.organization_id', $locked->organization_id)
                        ->where('active_campaign.id', '!=', $locked->id)
                        ->whereIn('active_campaign.status', ['running', 'paused']);
                })->exists();
            if ($hasPhoneConflict) {
                throw ValidationException::withMessages(['contacts' => 'Some contact numbers are now being dialed by another active campaign in this organization.']);
            }

            $locked->forceFill(['status' => 'running', 'started_at' => $locked->started_at ?? now(), 'finished_at' => null])->save();
        });

        RunCampaignJob::dispatch($campaign->id);

        return $campaign->refresh();
    }

    public function pause(Campaign $campaign): Campaign
    {
        DB::transaction(function () use ($campaign): void {
            $locked = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if ($locked->status !== 'running') {
                throw ValidationException::withMessages(['status' => 'Only a running campaign can be paused.']);
            }
            $locked->forceFill(['status' => 'paused'])->save();
        });

        return $campaign->refresh();
    }

    public function stop(Campaign $campaign): Campaign
    {
        DB::transaction(function () use ($campaign): void {
            $locked = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if (in_array($locked->status, ['stopped', 'completed'], true)) {
                return;
            }

            $locked->forceFill(['status' => 'stopped', 'finished_at' => now()])->save();
            $locked->contacts()->whereIn('status', ['pending', 'dialing', 'in_progress'])
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
        });

        return $campaign->refresh();
    }
}
