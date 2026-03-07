<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Daily reports
    |--------------------------------------------------------------------------
    |
    | PDF reports are written to a private disk so they are only reachable
    | through the authenticated download route. Reports older than the
    | retention period are removed by the reports:purge-old command.
    |
    */

    'reports' => [
        'disk' => env('REPORTS_DISK', 'local'),

        // Disk used by earlier versions of the application. It is only read
        // from so that previously generated reports can still be downloaded.
        'legacy_disk' => 'public',

        'retention_months' => (int) env('REPORTS_RETENTION_MONTHS', 6),
    ],

    /*
    |--------------------------------------------------------------------------
    | Seeder password
    |--------------------------------------------------------------------------
    |
    | Password assigned to the demo accounts created by UsersSeeder. It must
    | be set explicitly when seeding in production.
    |
    */

    'seeder_password' => env('SEEDER_PASSWORD'),

];
