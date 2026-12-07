<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Module 7: resume long upscale jobs whose queue worker stopped (needs `php artisan schedule:work` or a cron entry).
\Illuminate\Support\Facades\Schedule::command('cgstudio:post-watchdog')->everyMinute()->withoutOverlapping();
