<?php

namespace App\Modules;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/**
 * One scheduled command a package adds (ScheduleRegistry).
 *
 * @api
 */
final readonly class ScheduledCommand
{
    /**
     * @param  string  $command  The artisan command's name, such as `analytics:prune`.
     * @param  string  $cron  How often it runs, as a cron expression in UTC, such as `30 5 * * *` for daily at 05:30.
     * @param  array<int|string, mixed>  $parameters  Its arguments and options, as `Schedule::command()` takes them.
     * @param  bool  $withoutOverlapping  Skip a run while the last one is still going.
     * @param  bool  $onOneServer  With several servers running the scheduler, run it on one of them only.
     * @param  string|null  $heartbeat  The monitoring heartbeat it reports to, when one is installed.
     * @param  bool  $alsoOnDemo  It runs on the public demo too, not only on real installs.
     */
    public function __construct(
        public string $command,
        public string $cron,
        public array $parameters = [],
        public bool $withoutOverlapping = false,
        public bool $onOneServer = false,
        public ?string $heartbeat = null,
        public bool $alsoOnDemo = false,
    ) {}

    public function scheduleOn(Schedule $schedule): Event
    {
        $event = $schedule->command($this->command, $this->parameters)->cron($this->cron);

        if ($this->withoutOverlapping) {
            $event->withoutOverlapping();
        }

        if ($this->onOneServer) {
            $event->onOneServer();
        }

        if ($this->heartbeat !== null) {
            $event->heartbeat($this->heartbeat);
        }

        return $event;
    }
}
