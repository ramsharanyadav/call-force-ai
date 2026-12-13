<?php

namespace App\Jobs;

use App\Mail\MonthlyFinanceReportMail;
use App\Models\CallLedgerEntry;
use App\Models\MonthlyFinanceReport;
use App\Services\MonthlyFinanceReportRecipients;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendMonthlyFinanceReport implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 172800;

    public function __construct(public readonly int $reportId) {}

    public function uniqueId(): string
    {
        return (string) $this->reportId;
    }

    public function handle(MonthlyFinanceReportRecipients $recipients): void
    {
        $period = DB::transaction(function (): ?array {
            $report = MonthlyFinanceReport::query()->lockForUpdate()->findOrFail($this->reportId);
            if ($report->sent_at) {
                return null;
            }

            // A retry may continue a previously claimed job; a fresh duplicate must wait.
            if ($report->status === 'sending' && $this->attempts() <= 1) {
                return null;
            }

            $report->forceFill(['status' => 'sending', 'failure_message' => null])->save();

            return [
                'start' => $report->period_start->copy()->startOfDay(),
                'end_exclusive' => $report->period_end->copy()->addDay()->startOfDay(),
                'label' => $report->period_start->format('F Y'),
            ];
        }, attempts: 3);

        if ($period === null) {
            return;
        }

        $to = $recipients->all();
        if ($to === []) {
            $this->markFailed('No active Finance recipients are configured.');

            return;
        }

        $summary = $this->summarize($period['start'], $period['end_exclusive']);
        foreach ($to as $email) {
            Mail::to($email)->send(new MonthlyFinanceReportMail($summary, $period['label']));
        }

        DB::transaction(function () use ($to): void {
            $report = MonthlyFinanceReport::query()->lockForUpdate()->findOrFail($this->reportId);
            if (! $report->sent_at) {
                $report->forceFill([
                    'status' => 'sent',
                    'recipient_count' => count($to),
                    'sent_at' => now(),
                    'failure_message' => null,
                ])->save();
            }
        }, attempts: 3);
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed($exception?->getMessage() ?? 'Monthly finance email delivery failed.');
    }

    /** @return array<string, mixed> */
    private function summarize(Carbon $start, Carbon $endExclusive): array
    {
        $calls = CallLedgerEntry::query()
            ->where('started_at', '>=', $start)
            ->where('started_at', '<', $endExclusive);

        $totals = (clone $calls)->selectRaw(
            'COUNT(*) as calls_count, COALESCE(SUM(cost_paise), 0) as cost_paise, COALESCE(SUM(revenue_paise), 0) as revenue_paise'
        )->first();

        $organizations = (clone $calls)
            ->join('organizations', 'organizations.id', '=', 'call_ledger_entries.organization_id')
            ->selectRaw('organizations.id as organization_id, organizations.name as organization_name, COUNT(*) as calls_count, SUM(call_ledger_entries.cost_paise) as cost_paise, SUM(call_ledger_entries.revenue_paise) as revenue_paise')
            ->groupBy('organizations.id', 'organizations.name')
            ->orderBy('organizations.name')
            ->get()
            ->map(function ($row): array {
                $cost = (int) $row->cost_paise;
                $revenue = (int) $row->revenue_paise;

                return [
                    'organization_id' => (int) $row->organization_id,
                    'organization_name' => $row->organization_name,
                    'calls_count' => (int) $row->calls_count,
                    'cost_paise' => $cost,
                    'revenue_paise' => $revenue,
                    'profit_paise' => $revenue - $cost,
                    'margin_bps' => $revenue === 0 ? null : intdiv(($revenue - $cost) * 10000, $revenue),
                ];
            })->all();

        $cost = (int) $totals->cost_paise;
        $revenue = (int) $totals->revenue_paise;

        return [
            'calls_count' => (int) $totals->calls_count,
            'cost_paise' => $cost,
            'revenue_paise' => $revenue,
            'profit_paise' => $revenue - $cost,
            'organizations' => $organizations,
        ];
    }

    private function markFailed(string $message): void
    {
        MonthlyFinanceReport::query()->whereKey($this->reportId)->update([
            'status' => 'failed',
            'failure_message' => mb_substr($message, 0, 4000),
            'updated_at' => now(),
        ]);
    }
}
