<?php

namespace App\Backup;

use App\Install\InstallRecord;
use App\Tenancy\SingleTenantResolver;
use App\Tenancy\TenantResolver;
use Throwable;

/**
 * The nightly tekstacks:backup: whether it runs, and whether its switch is offered in Settings. The switch is the
 * install's, kept with the install state, so only the core's single company resolver offers it: where a package serves
 * many companies, one company's Admin must never turn off backups for every company. Write it through SaveNightlyBackup.
 *
 * A package that backs the install up its own way turns it off for good from its provider's boot():
 *
 *     $this->app->make(\App\Backup\NightlyBackup::class)->replace();
 *
 * routes/console.php then leaves tekstacks:backup off the schedule entirely, whatever the Settings switch says. The
 * command itself still runs by hand. One instance per app (a singleton), so the call holds for the scheduler's run.
 *
 * @api
 */
class NightlyBackup
{
    private bool $replaced = false;

    /** Takes the nightly backup off the schedule: a package's own backup runs instead. */
    public function replace(): void
    {
        $this->replaced = true;
    }

    /** Whether a package took the nightly backup off the schedule. */
    public function replaced(): bool
    {
        return $this->replaced;
    }

    /** Whether Settings offers the switch to the company's Admins. */
    public function offered(): bool
    {
        return app(TenantResolver::class) instanceof SingleTenantResolver;
    }

    /**
     * Whether the nightly backup runs: on until an Admin turns it off. When the state cannot be read it counts as on, so
     * the backup is tried and its failure reaches the Admins, rather than nights passing with no backup and no word.
     */
    public function on(): bool
    {
        try {
            return (bool) (InstallRecord::query()->value('nightly_backup') ?? true);
        } catch (Throwable) {
            return true;
        }
    }
}
