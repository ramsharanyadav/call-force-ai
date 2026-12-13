<?php

namespace App\Console\Commands;

use App\Jobs\SendMonthlyFinanceReport;
use App\Models\MonthlyFinanceReport;
use App\Services\MonthlyFinanceReportRecipients;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class DispatchMonthlyFinanceReport extends Command
{
    protected $signature = 'finance:dispatch-monthly-report {--period= : Report period in YYYY-MM format} {--sync : Send immediately without the queue}';

    protected $description = 'Send or queue a completed monthly finance report for Finance users';

    public function handle(MonthlyFinanceReportRecipients $recipients): int
    {
        $periodValue = $this->option('period') ?: CarbonImmutable::now()->subMonthNoOverflow()->format('Y-m');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodValue)) {
            $this->error('The period must use YYYY-MM format.');

            return self::FAILURE;
        }

        $periodStart = CarbonImmutable::createFromFormat('!Y-m', $periodValue, config('app.timezone'));
        if (! $periodStart || $periodStart->startOfMonth()->greaterThanOrEqualTo(CarbonImmutable::now()->startOfMonth())) {
            $this->error('A report can only be generated for a completed month.');

            return self::FAILURE;
        }

        $to = $recipients->all();
        if ($to === []) {
            $this->warn('No Finance report recipients are configured; no report was queued.');

            return self::SUCCESS;
        }

        $start = $periodStart->startOfMonth();
        $end = $start->endOfMonth();
        $report = MonthlyFinanceReport::query()->firstOrCreate(
            ['period_start' => $start->toDateString()],
            ['period_end' => $end->toDateString(), 'status' => 'pending'],
        );

        if ($report->sent_at) {
            $this->info('The finance report for '.$periodValue.' was already sent.');

            return self::SUCCESS;
        }

        $retryAfter = now()->subHours((int) config('finance_reports.dispatch_retry_after_hours', 24));
        if (! $this->option('sync') && in_array($report->status, ['queued', 'sending'], true) && $report->dispatched_at?->greaterThan($retryAfter)) {
            $this->info('The finance report for '.$periodValue.' is already queued or being sent.');

            return self::SUCCESS;
        }

        $report->forceFill([
            'period_end' => $end->toDateString(),
            'status' => 'queued',
            'recipient_count' => count($to),
            'dispatched_at' => now(),
            'failure_message' => null,
        ])->save();

        try {
            if ($this->option('sync')) {
                SendMonthlyFinanceReport::dispatchSync($report->id);
            } else {
                SendMonthlyFinanceReport::dispatch($report->id);
            }
        } catch (Throwable $exception) {
            $report->forceFill([
                'status' => 'failed',
                'failure_message' => mb_substr($exception->getMessage(), 0, 4000),
            ])->save();
            $verb = $this->option('sync') ? 'sent' : 'queued';
            $this->error('The monthly report could not be '.$verb.': '.$exception->getMessage());

            return self::FAILURE;
        }

        $message = $this->option('sync') ? 'Sent' : 'Queued';
        $this->info($message.' the finance report for '.$periodValue.' to '.count($to).' recipient(s).');

        return self::SUCCESS;
    }
}
