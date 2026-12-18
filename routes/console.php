<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Module 7: resume long upscale jobs whose queue worker stopped (needs `php artisan schedule:work` or a cron entry).
\Illuminate\Support\Facades\Schedule::command('cgstudio:post-watchdog')->everyMinute()->withoutOverlapping();

// V1.41 AM-017: rolling five-year job history retention (only scopes with automatic deletion ON).
\Illuminate\Support\Facades\Schedule::command('cgstudio:history-retention')->dailyAt('03:15')->withoutOverlapping();
