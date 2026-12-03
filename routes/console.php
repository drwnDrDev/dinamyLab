<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('parametros:actualizar-defaults')
    ->monthlyOn(14, '03:00')
    ->timezone('America/Bogota')
    ->withoutOverlapping(120)
    ->onOneServer()
    ->runInBackground();

if (config('backups.enabled')) {
    Schedule::command('db:backup')
        ->cron(config('backups.schedule'))
        ->timezone(config('backups.timezone'));
}

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
