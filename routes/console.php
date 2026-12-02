<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// SPEC-06 §4: cierre diario idempotente (cron: `* * * * * php artisan schedule:run`).
Schedule::command('attendance:evaluate')->everyMinute()->withoutOverlapping();
// SPEC-06 §8: referencia de hora una vez al día.
Schedule::command('clock:check-drift')->dailyAt('03:00');
// H10: respaldo propio diario (el administrador conserva además una copia fuera del servidor).
Schedule::command('db:backup --verify --keep=14')->dailyAt('02:30')->withoutOverlapping();
