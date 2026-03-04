<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| - Generate the daily report every night
| - Purge reports older than the configured retention period
|
| On the server a cron entry must run the scheduler every minute:
| * * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
*/

Schedule::command('reports:generate-daily')->dailyAt('23:55');
Schedule::command('reports:purge-old')->dailyAt('23:58');
