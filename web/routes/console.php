<?php

use Illuminate\Support\Facades\Schedule;

// Run the scheduler every minute from cron / Task Scheduler:  php artisan schedule:run
// Heartbeat the developer panel reads to tell whether cron / schedule:run is really running.
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put('scheduler:heartbeat', now(), now()->addMinutes(10)))->everyMinute()->name('heartbeat');
Schedule::command('appointments:expire-pending')->everyMinute()->withoutOverlapping();
Schedule::command('consultations:monitor')->everyMinute()->withoutOverlapping();
// 30-minute, 10-minute and start-time reminders: every minute, so each lands within a minute of its moment (IST or any zone: they are
// measured from the booked start instant). Queued as SendAppointmentReminder jobs; with QUEUE_CONNECTION=database run `php artisan queue:work`.
Schedule::command('appointments:send-reminders')->everyMinute()->withoutOverlapping(5);
Schedule::command('video:close-stale')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('retention:prune')->dailyAt('03:30');
// Expired password-reset tokens
Schedule::command('auth:clear-resets')->daily();
// Hospital subscriptions: renewal reminders (7 days / 1 day before) and expiry (pauses new bookings).
Schedule::command('subscriptions:expire')->dailyAt('06:00')->withoutOverlapping();
// Operator alerts (error spikes, payment failures, stuck payments, scheduler down): super admins, deduplicated hourly.
Schedule::command('monitor:alerts')->everyTenMinutes()->withoutOverlapping();
// Statuses stay honest without a click: finished calls become Completed, rooms nobody joined become No-show (an hour after the booked end).
Schedule::command('appointments:close-finished')->everyFiveMinutes()->withoutOverlapping();

// Queued work (reminder jobs, e-mail, push) must run without anybody keeping a worker process alive: when the queue is a real
// driver, drain it every minute from the scheduler (a shared host with only a cron entry works). With the sync queue
// there is nothing to drain: jobs already ran inside the request / command that created them.
if (config('queue.default') !== 'sync') {
    Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3 --queue=default')->everyMinute()->withoutOverlapping(2)->name('queue-worker');
    Schedule::command('queue:prune-failed --hours=336')->daily();
}
