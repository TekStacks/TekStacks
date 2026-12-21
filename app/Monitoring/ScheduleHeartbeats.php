<?php

namespace App\Monitoring;

use Illuminate\Console\Scheduling\Event;

/**
 * The schedule's `->heartbeat('job-name')`: it pings the bound Heartbeat on success and fails it with the exit code on
 * failure. The failure names the job, never the command line, which can carry a password.
 *
 * The core defines the macro itself, so the schedule works with no monitoring package installed. It replaces any
 * macro of the same name a package defined first, so every report goes through the core's contract.
 */
final class ScheduleHeartbeats
{
    public static function register(): void
    {
        Event::macro('heartbeat', function (string $job) {
            /** @var Event $this */
            $this->onSuccess(fn () => app(Heartbeat::class)->ping($job));
            $this->onFailure(function () use ($job) {
                app(Heartbeat::class)->fail($job, "{$job} failed".($this->exitCode !== null ? " with exit code {$this->exitCode}" : ''));
            });

            return $this;
        });
    }
}
