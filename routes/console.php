<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Deletes job applications (and their CVs) past their retention period, see `JobApplication::prunable()`.
Schedule::command('model:prune')->daily();

// Plans the next visits of regular cleans, a few weeks ahead (see App\Bookings\SeriesGenerator).
Schedule::command('bookings:generate-series')->dailyAt('02:00')->withoutOverlapping();

// Emails customers a reminder `reminder_hours` before a confirmed clean (once; a move resets it).
Schedule::command('bookings:send-reminders')->hourly()->withoutOverlapping();

// The team's list of today's cleans, first thing in the morning (Adelaide time).
Schedule::command('bookings:daily-digest')->dailyAt('07:00');
