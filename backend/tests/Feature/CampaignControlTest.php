<?php

namespace Tests\Feature;

use App\Jobs\RunCampaignJob;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class CampaignControlTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_campaign_can_be_paused_and_resumed(): void
    {
        Bus::fake();
        [$user, $campaign] = $this->campaignFixture();

        $this->actingAs($user)->postJson("/api/campaigns/{$campaign->id}/start")->assertOk()->assertJsonPath('data.status', 'running');
        $this->actingAs($user)->postJson("/api/campaigns/{$campaign->id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');
        $this->actingAs($user)->postJson("/api/campaigns/{$campaign->id}/resume")->assertOk()->assertJsonPath('data.status', 'running');

        Bus::assertDispatchedTimes(RunCampaignJob::class, 2);
    }

    public function test_stopping_a_campaign_cancels_pending_contacts(): void
    {
        Bus::fake();
        [$user, $campaign] = $this->campaignFixture();
        $campaign->contacts()->create(['phone_e164' => '+14155550123', 'status' => 'pending']);

        $this->actingAs($user)->postJson("/api/campaigns/{$campaign->id}/start")->assertOk();
        $this->actingAs($user)->postJson("/api/campaigns/{$campaign->id}/stop")->assertOk()->assertJsonPath('data.status', 'stopped');

        $this->assertDatabaseHas('campaign_contacts', ['campaign_id' => $campaign->id, 'phone_e164' => '+14155550123', 'status' => 'cancelled']);
    }

    /** @return array{User, Campaign} */
    private function campaignFixture(): array
    {
        $organization = Organization::query()->create(['name' => 'Campaign Test Org', 'status' => 'active']);
        $agent = Agent::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Outbound Test Agent',
            'status' => 'active',
            'direction' => 'outbound',
            'channel' => 'web',
        ]);
        $campaign = Campaign::query()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'name' => 'Control test campaign',
            'status' => 'draft',
        ]);
        $user = User::factory()->create();
        $user->assignRole('Support');

        return [$user, $campaign];
    }
}
