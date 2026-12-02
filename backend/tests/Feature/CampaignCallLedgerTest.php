<?php

namespace Tests\Feature;

use App\Jobs\CompleteCampaignContactJob;
use App\Jobs\RunCampaignJob;
use App\Models\Agent;
use App\Models\CallLedgerEntry;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\Wallet;
use App\Services\Campaigns\FakeDialer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\TestCase;

class CampaignCallLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_fake_dial_attempt_gets_a_ledger_row_and_answered_call_is_billed(): void
    {
        Bus::fake();
        config(['campaigns.cost_per_minute_paise' => 100, 'campaigns.revenue_per_minute_paise' => 150]);

        $organization = Organization::query()->create(['name' => 'Ledger Campaign Org', 'status' => 'active']);
        Wallet::query()->create(['organization_id' => $organization->id, 'balance_paise' => 10000, 'currency' => 'INR']);
        $agent = Agent::query()->create([
            'organization_id' => $organization->id, 'name' => 'Ledger Agent', 'status' => 'active',
            'direction' => 'outbound', 'channel' => 'web',
        ]);
        $campaign = Campaign::query()->create([
            'organization_id' => $organization->id, 'agent_id' => $agent->id,
            'name' => 'Ledger campaign', 'outbound_number' => '+14155550999', 'status' => 'running',
        ]);
        $declined = $campaign->contacts()->create(['phone_e164' => '+14155550101', 'status' => 'pending']);
        $answered = $campaign->contacts()->create(['phone_e164' => '+14155550102', 'status' => 'pending']);

        $dialer = Mockery::mock(FakeDialer::class);
        $dialer->shouldReceive('outcome')->twice()->andReturn('declined', 'answered');
        $dialer->shouldReceive('durationSeconds')->once()->andReturn(65);
        $job = new RunCampaignJob($campaign->id);
        $job->handle($dialer);
        $job->handle($dialer);

        $this->assertDatabaseHas('call_ledger_entries', [
            'call_reference' => 'campaign-contact-'.$declined->id.'-attempt-1',
            'status' => 'declined', 'cost_paise' => 0, 'revenue_paise' => 0,
        ]);
        $this->assertDatabaseHas('call_ledger_entries', [
            'call_reference' => 'campaign-contact-'.$answered->id.'-attempt-1', 'status' => 'in_progress',
        ]);

        (new CompleteCampaignContactJob($answered->id))->handle();

        $this->assertDatabaseHas('call_ledger_entries', [
            'call_reference' => 'campaign-contact-'.$answered->id.'-attempt-1',
            'status' => 'answered', 'cost_paise' => 200, 'revenue_paise' => 300,
        ]);
        $this->assertSame(2, CallLedgerEntry::query()->where('organization_id', $organization->id)->count());
    }
}
