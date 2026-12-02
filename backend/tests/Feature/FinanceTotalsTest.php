<?php

namespace Tests\Feature;

use App\Models\CallLedgerEntry;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class FinanceTotalsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_finance_summary_calculates_totals_and_filters_losses(): void
    {
        $profitOrg = Organization::query()->create(['name' => 'Profit Org', 'status' => 'active']);
        $lossOrg = Organization::query()->create(['name' => 'Loss Org', 'status' => 'active']);
        $reportDay = now()->addDay();
        CallLedgerEntry::query()->create([
            'organization_id' => $profitOrg->id, 'call_reference' => 'call-profit', 'direction' => 'outbound',
            'status' => 'answered', 'started_at' => $reportDay, 'duration_seconds' => 60,
            'cost_paise' => 1500, 'revenue_paise' => 2000,
        ]);
        CallLedgerEntry::query()->create([
            'organization_id' => $lossOrg->id, 'call_reference' => 'call-loss', 'direction' => 'inbound',
            'status' => 'answered', 'started_at' => $reportDay, 'duration_seconds' => 60,
            'cost_paise' => 1300, 'revenue_paise' => 1000,
        ]);
        $financeUser = User::factory()->create();
        $financeUser->assignRole('Finance');

        $period = '?started_from='.$reportDay->toDateString().'&started_to='.$reportDay->toDateString();
        $this->actingAs($financeUser)->getJson('/api/finance/summary'.$period)
            ->assertOk()
            ->assertJsonPath('data.calls_count', 2)
            ->assertJsonPath('data.cost_paise', 2800)
            ->assertJsonPath('data.revenue_paise', 3000)
            ->assertJsonPath('data.profit_paise', 200)
            ->assertJsonPath('data.margin_bps', 666)
            ->assertJsonPath('data.organizations.0.profit_paise', -300);

        $this->actingAs($financeUser)->getJson('/api/finance/calls'.$period.'&profit_filter=loss')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.call_reference', 'call-loss')
            ->assertJsonPath('data.0.profit_paise', -300);
    }
}
