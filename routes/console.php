<?php

use App\Models\Bet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Deletes bets for good once they have been deleted for Bet::DAYS_KEPT_DELETED days.
Schedule::command('model:prune', ['--model' => [Bet::class]])->daily();

// Sets account exchange rates from the ECB's reference rates (4.7), published on working
// days around 16:00 Central European Time.
Schedule::command('rates:update')->dailyAt('17:00')->timezone('Europe/Berlin');
