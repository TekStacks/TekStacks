<?php

use App\Backup\NightlyBackup;
use App\Demo\Demo;
use App\Files\ChunkedUploads;
use App\Install\ReleaseCheck;
use App\Models\InboxMessage;
use App\Models\PhoneHandOff;
use App\Models\SignInCode;
use App\Models\UserNotification;
use App\Modules\ScheduleRegistry;
use Illuminate\Support\Facades\Schedule;

// onOneServer() takes a lock in the cache (Redis), so every server running the scheduler must share it. Upload
// chunks live on each server's own disk, so their pruning runs everywhere.

Schedule::command('model:prune', ['--model' => [SignInCode::class, PhoneHandOff::class, UserNotification::class, InboxMessage::class]])->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('exports:prune')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('incoming:prune')->daily()->withoutOverlapping()->onOneServer();
Schedule::call(fn () => ChunkedUploads::prune())->daily()->name('prune-upload-chunks');

if (Demo::active()) {
    // The public demo runs without Redis, Horizon or a GeoIP database; billing, reminders, domain and service
    // checks and backups are for real customers and do not run here.
    Schedule::command('demo:reset')->cron(Demo::cron())->withoutOverlapping()->onOneServer();
    app(ScheduleRegistry::class)->scheduleOnDemo(Schedule::getFacadeRoot());

    return;
}

// Horizon and its snapshots need Redis; the database queue has no Horizon to measure.
if (config('queue.default') === 'redis') {
    Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
}
// Heartbeats (App\Monitoring\Heartbeat: a monitoring package's, nothing without one): each job pings on success and
// fails with its exit code.
Schedule::command('services:check')->dailyAt('05:30')->withoutOverlapping()->onOneServer()->heartbeat('services-check');
Schedule::command('services:remind')->dailyAt('13:00')->withoutOverlapping()->onOneServer()->heartbeat('services-remind');
Schedule::command('equipment:remind')->dailyAt('13:05')->withoutOverlapping()->onOneServer();
Schedule::command('loans:remind')->dailyAt('13:15')->withoutOverlapping()->onOneServer();
Schedule::command('incoming:digest')->dailyAt('13:20')->withoutOverlapping()->onOneServer();
Schedule::command('locations:geocode')->hourlyAt(35)->withoutOverlapping()->onOneServer();
// Hourly, so a connection whose adapter asks for less than a day between syncs is synced on time.
Schedule::command('sources:sync')->hourly()->withoutOverlapping()->onOneServer();
// Community's nightly archive, keeping the last seven; an Admin turns it off in Settings, Backups. The switch is
// read when the scheduler runs, never here, so artisan still starts before the database is set up. A package that backs
// the install up its own way takes it off the schedule (NightlyBackup::replace()).
if (! app(NightlyBackup::class)->replaced()) {
    Schedule::command('tekstacks:backup')->dailyAt('03:00')->when(fn () => app(NightlyBackup::class)->on())->withoutOverlapping()->onOneServer();
}

Schedule::command('tekstacks:release-check')->dailyAt('04:15')->when(fn () => app(ReleaseCheck::class)->on())->withoutOverlapping()->onOneServer();

app(ScheduleRegistry::class)->scheduleOn(Schedule::getFacadeRoot());
