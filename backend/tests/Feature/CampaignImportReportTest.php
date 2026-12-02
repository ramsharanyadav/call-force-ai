<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CampaignImportReportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_campaign_keeps_contact_context_custom_columns_and_exports_them(): void
    {
        $organization = Organization::query()->create(['name' => 'Import Test Org', 'status' => 'active']);
        $agent = Agent::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Import Test Agent',
            'status' => 'active',
            'direction' => 'outbound',
            'channel' => 'web',
        ]);
        $support = User::factory()->create();
        $support->assignRole('Support');

        $response = $this->actingAs($support)->postJson('/api/campaigns', [
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'name' => 'Context import',
            'outbound_number' => '+14155550999',
            'file' => UploadedFile::fake()->createWithContent('contacts.csv',
                "name,phone,context,company\nAsha,+14155550101,Asked about pricing,Acme\nAsha duplicate,+14155550101,Duplicate,Other\nInvalid,555,No country code,Example\n"),
        ])->assertCreated()->assertJsonPath('data.outbound_number', '+14155550999')
            ->assertJsonPath('import.accepted', 1)
            ->assertJsonPath('import.duplicates', 1)
            ->assertJsonPath('import.invalid', 1);

        $campaignId = $response->json('data.id');
        $contact = CampaignContact::query()->where('campaign_id', $campaignId)->firstOrFail();
        $this->assertSame('Asked about pricing', $contact->context);
        $this->assertSame(['company' => 'Acme'], $contact->custom_fields);

        $report = $this->actingAs($support)->get('/api/campaigns/'.$campaignId.'/report/export')->assertOk();
        $csv = $report->streamedContent();
        $this->assertStringContainsString('outbound_number', $csv);
        $this->assertStringContainsString('context', $csv);
        $this->assertStringContainsString('company', $csv);
        $this->assertStringContainsString('Asked about pricing', $csv);
        $this->assertStringContainsString('Acme', $csv);
    }
}
