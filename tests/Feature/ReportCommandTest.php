<?php

namespace Tests\Feature;

use Tests\TestCase;

class ReportCommandTest extends TestCase
{
    public function test_the_daily_report_command_rejects_an_invalid_date(): void
    {
        $this->artisan('reports:generate-daily', ['date' => '2026-02-30'])
            ->expectsOutputToContain('valid date')
            ->assertExitCode(2);
    }
}
