<?php

namespace App\Console\Commands;

use App\Services\ReportService;
use Illuminate\Console\Command;

class GenerateDailyReport extends Command
{
    protected $signature = 'reports:generate-daily {date? : Date in Y-m-d, default today}';

    protected $description = 'Generate daily report PDF and store in DB + send to Telegram';

    public function handle(ReportService $service): int
    {
        $date = $this->argument('date') ?: now()->toDateString();

        $parsed = \DateTime::createFromFormat('!Y-m-d', $date);
        if (! $parsed || $parsed->format('Y-m-d') !== $date) {
            $this->error('The date must be a valid date in Y-m-d format, for example 2026-01-31.');

            return Command::INVALID;
        }

        $report = $service->generateDaily($date, null, true);

        $this->info('Daily report generated: '.$report->report_date->toDateString());

        return Command::SUCCESS;
    }
}
