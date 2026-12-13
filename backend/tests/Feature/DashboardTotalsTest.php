<?php

namespace Tests\Feature;

use App\Models\CallLedgerEntry;
use App\Models\Organization;
use App\Models\User;
use App\Services\DashboardService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DashboardTotalsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_month_cards_match_the_current_month_chart_bucket(): void
    {
        $baseline = app(DashboardService::class)->data();
        $organization = Organization::query()->create(['name' => 'Dashboard totals org', 'status' => 'active']);
        CallLedgerEntry::query()->create([
            'organization_id' => $organization->id,
            'call_reference' => 'dashboard-current-month-call',
            'direction' => 'outbound',
            'status' => 'answered',
            'started_at' => now(),
            'duration_seconds' => 60,
            'cost_paise' => 900,
            'revenue_paise' => 1400,
        ]);
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        $response = $this->actingAs($admin)->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.calls_this_month', $baseline['calls_this_month'] + 1)
            ->assertJsonPath('data.revenue_this_month_paise', $baseline['revenue_this_month_paise'] + 1400)
            ->assertJsonPath('data.cost_this_month_paise', $baseline['cost_this_month_paise'] + 900)
            ->assertJsonPath('data.profit_this_month_paise', $baseline['profit_this_month_paise'] + 500);

        $trend = $response->json('data.monthly_trend');
        $currentBucket = end($trend);
        $this->assertSame($response->json('data.revenue_this_month_paise'), $currentBucket['revenue_paise']);
        $this->assertSame($response->json('data.cost_this_month_paise'), $currentBucket['cost_paise']);
        $this->assertSame($response->json('data.profit_this_month_paise'), $currentBucket['profit_paise']);
    }
}
