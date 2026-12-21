<?php

namespace App\Modules;

use Illuminate\Console\Scheduling\Schedule;

/**
 * The scheduled commands packages add. A package adds them from its provider's boot():
 *
 *     $this->app->make(\App\Modules\ScheduleRegistry::class)
 *         ->add(new ScheduledCommand('analytics:prune', '30 5 * * *', withoutOverlapping: true, onOneServer: true));
 *
 * routes/console.php puts them on the schedule beside the core's own on real installs. The public demo runs only those
 * flagged `alsoOnDemo`.
 *
 * @api
 */
final class ScheduleRegistry
{
    /** @var list<ScheduledCommand> */
    private array $commands = [];

    public function add(ScheduledCommand $command): static
    {
        $this->commands[] = $command;

        return $this;
    }

    /** @return list<ScheduledCommand> in the order they were added */
    public function all(): array
    {
        return $this->commands;
    }

    public function scheduleOn(Schedule $schedule): void
    {
        foreach ($this->commands as $command) {
            $command->scheduleOn($schedule);
        }
    }

    /** The public demo's share: only the commands flagged alsoOnDemo. */
    public function scheduleOnDemo(Schedule $schedule): void
    {
        foreach ($this->commands as $command) {
            if ($command->alsoOnDemo) {
                $command->scheduleOn($schedule);
            }
        }
    }
}
