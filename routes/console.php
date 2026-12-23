<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Trip files a company chose to keep only for a while after the trip.
Schedule::command('documents:prune')->dailyAt('02:30')->withoutOverlapping();

// Nightly backup of the database and trip files, old ones cleared first;
// a morning check mails the admin if last night's backup is missing.
Schedule::command('backup:clean')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('09:00');
