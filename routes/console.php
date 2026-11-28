<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('backup:run --no-media')
    ->dailyAt('03:15')
    ->timezone('Europe/Moscow')
    ->withoutOverlapping()
    ->onFailure(function (): void {
        report(new RuntimeException('Scheduled backup failed'));
    });

Schedule::command('queue:prune-batches --hours=48')
    ->dailyAt('04:00')
    ->timezone('Europe/Moscow')
    ->withoutOverlapping();

Schedule::command('media:fail-stale-processing')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15);
