<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Commands
|--------------------------------------------------------------------------
*/

// Transition cohort statuses daily at midnight
Schedule::command('cohorts:transition')
    ->dailyAt('00:00')
    ->appendOutputTo(storage_path('logs/cohort-transitions.log'));

// Complete internships past their end date and open attestation drafts
Schedule::command('internships:complete-expired')
    ->dailyAt('00:10')
    ->appendOutputTo(storage_path('logs/internship-completions.log'));

// Pair fellows waiting for a review partner (collaborative activities); flag long waits to admins
Schedule::command('curriculum:match-review-partners')->dailyAt('07:00')->withoutOverlapping();

// Weekly bar: evaluate the week that just ended (warnings, penalties, holds)
Schedule::command('standing:evaluate')->weeklyOn(1, '01:00')->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/weekly-standing.log'));

// Early warning: kind nudges for fellows who are struggling (each signal at most once a week)
Schedule::command('support:nudge')->dailyAt('08:30')->withoutOverlapping();

// Who the team should write to: worked out a few times a day for the activity bubble (nothing is sent)
Schedule::command('support:watch')->cron('10 6,10,14,18 * * *')->timezone('Africa/Douala')->withoutOverlapping();

// Evening phone reminder about what is left on today's list (Cameroon time; only devices that turned it on)
Schedule::command('today:remind')->dailyAt(config('pwa.push.reminder_at', '19:00'))->timezone('Africa/Douala')->withoutOverlapping();

// WhatsApp notices: send what waits (nothing happens while WhatsApp is off), and look after the connection before the day starts
Schedule::command('whatsapp:send')->everyMinute()->withoutOverlapping(5);
Schedule::command('whatsapp:check')->dailyAt('06:30')->timezone('Africa/Douala')->withoutOverlapping();

// Things with a date: a fee that is due in 3 days, and the interview tomorrow (the bell, and WhatsApp for those who agreed)
Schedule::command('notices:ahead fees')->dailyAt('09:00')->timezone('Africa/Douala')->withoutOverlapping();
Schedule::command('notices:ahead interviews')->dailyAt('16:00')->timezone('Africa/Douala')->withoutOverlapping();

// Mock interviews left open (30 min idle or 2 h after start) are cancelled as abandoned: never scored or counted
Schedule::command('interviews:expire')->everyTenMinutes()->withoutOverlapping();

// Kickstart Rounds: after a round ends, judge large inputs, rank, check copying, award badges, notify
Schedule::command('kickstart:finalize')->everyFiveMinutes()->withoutOverlapping();

// Online fee payments (Fapshi): confirm payments whose one-shot webhook never arrived
Schedule::command('fapshi:reconcile')->everyFiveMinutes()->withoutOverlapping();
