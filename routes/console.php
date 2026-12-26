<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;
Schedule::command('library:check-overdue')->dailyAt('08:00');
Schedule::command('news:publish-scheduled')->everyMinute();
Schedule::command('followup:generate-expected')->dailyAt('00:01');
Schedule::command('followup:daily-reminders')->everyMinute();
Schedule::command('followup:weekly-reports')->thursdays()->at('15:00');
Schedule::command('exams:send-reminders')->dailyAt('13:00');
Schedule::command('visits:send-reminders')->dailyAt('08:00');
Schedule::command('notifications:dispatch-scheduled')->everyMinute();
Schedule::command('notifications:escalate-overdue')->everyFifteenMinutes();
Schedule::command('finance:evaluate-overdue-holds')->dailyAt('07:30');
Schedule::command('transport:generate-daily-trips')->dailyAt('05:30')->withoutOverlapping();
Schedule::command('transport:check-expiries')->dailyAt('07:45')->withoutOverlapping();
Schedule::command('finance:send-installment-reminders')->dailyAt('08:30');
Schedule::command('backups:run')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('logs:prune')->fridays()->at('03:00')->withoutOverlapping();
Schedule::command('queue:work --stop-when-empty')->everyMinute();
