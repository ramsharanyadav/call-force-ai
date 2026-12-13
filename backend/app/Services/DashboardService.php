<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\CallLedgerEntry;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DashboardService
{
    public function data(): array
    {
        $monthStart = now()->startOfMonth();
        $now = now();
        $trendStart = $monthStart->copy()->subMonths(11);

        $driver = DB::connection()->getDriverName();

        $monthExpression = match ($driver) {
            'mysql', 'mariadb' => "DATE_FORMAT(started_at, '%Y-%m')",
            'sqlite' => "strftime('%Y-%m', started_at)",
            default => throw new RuntimeException("Unsupported database driver: {$driver}"),
        };

        $monthlyRows = CallLedgerEntry::query()
            ->whereBetween('started_at', [$trendStart, $now])
            ->selectRaw("
                {$monthExpression} as month,
                COUNT(*) as calls_count,
                SUM(cost_paise) as cost_paise,
                SUM(revenue_paise) as revenue_paise
            ")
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

        $currentMonth = $monthlyRows->get($monthStart->format('Y-m'));
        $cost = (int) ($currentMonth->cost_paise ?? 0);
        $revenue = (int) ($currentMonth->revenue_paise ?? 0);

        return [
            'active_organizations' => Organization::query()->where('status', 'active')->count(),
            'inactive_organizations' => Organization::query()->where('status', 'inactive')->count(),
            'active_agents' => Agent::query()->where('status', 'active')->count(),
            'calls_this_month' => (int) ($currentMonth->calls_count ?? 0),
            'revenue_this_month_paise' => $revenue,
            'cost_this_month_paise' => $cost,
            'profit_this_month_paise' => $revenue - $cost,
            'monthly_trend' => $trend,
        ];
    }
}
