<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Jadwal pemeliharaan otomatis (PRD 7.8)
Schedule::command('bookings:expire-pending')->everyFifteenMinutes();
Schedule::command('files:sweep-temp')->daily();
