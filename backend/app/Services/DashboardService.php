<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\CallLedgerEntry;
use App\Models\Organization;
class DashboardService
{
    public function data(): array
    {
        $monthStart = now()->startOfMonth();
        $now = now();
        $monthTotals = CallLedgerEntry::query()
            ->whereBetween('started_at', [$monthStart, $now])
            ->selectRaw('COUNT(*) as calls_count, COALESCE(SUM(cost_paise), 0) as cost_paise, COALESCE(SUM(revenue_paise), 0) as revenue_paise')
            ->first();

        $trendStart = $monthStart->copy()->subMonths(11);
        $monthlyRows = CallLedgerEntry::query()
            ->whereBetween('started_at', [$trendStart, $now])
            ->selectRaw("DATE_FORMAT(started_at, '%Y-%m') as month, SUM(cost_paise) as cost_paise, SUM(revenue_paise) as revenue_paise")
            ->groupBy('month')
            ->get()
            ->keyBy('month');

        $trend = [];
        for ($offset = 11; $offset >= 0; $offset--) {
            $month = $monthStart->copy()->subMonths($offset);
            $key = $month->format('Y-m');
            $row = $monthlyRows->get($key);
            $cost = (int) ($row->cost_paise ?? 0);
            $revenue = (int) ($row->revenue_paise ?? 0);
            $trend[] = [
                'month' => $key,
                'label' => $month->format('M y'),
                'revenue_paise' => $revenue,
                'cost_paise' => $cost,
                'profit_paise' => $revenue - $cost,
            ];
        }

        $cost = (int) $monthTotals->cost_paise;
        $revenue = (int) $monthTotals->revenue_paise;

        return [
            'active_organizations' => Organization::query()->where('status', 'active')->count(),
            'inactive_organizations' => Organization::query()->where('status', 'inactive')->count(),
            'active_agents' => Agent::query()->where('status', 'active')->count(),
            'calls_this_month' => (int) $monthTotals->calls_count,
            'revenue_this_month_paise' => $revenue,
            'cost_this_month_paise' => $cost,
            'profit_this_month_paise' => $revenue - $cost,
            'monthly_trend' => $trend,
        ];
    }
}
