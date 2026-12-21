<?php

namespace App\Install;

use Throwable;

/**
 * Whether this install is sealed (finished installing) and the version of TekStacks that last migrated it. Readable
 * with no company set, since the state exists before any company does.
 */
class InstallState
{
    /**
     * Whether the install is sealed. It never throws: when the state cannot be read (the server is down, the database
     * or the table is missing), a configured install counts as sealed, so a database
     * outage can never open the installer on a live install. Unsealing needs the database anyway.
     */
    public function sealed(): bool
    {
        try {
            return InstallRecord::query()->whereNotNull('sealed_at')->exists();
        } catch (Throwable) {
            return $this->configured();
        }
    }

    /**
     * The version that last migrated this install, or null when none is recorded. It throws when the state cannot be
     * read, so an unknown version is never mistaken for none.
     */
    public function version(): ?string
    {
        return InstallRecord::query()->value('version');
    }

    /**
     * Whether a server database is configured, read from the configuration alone. TekStacks runs on MariaDB (or MySQL);
     * a checkout with no DB_CONNECTION falls back to Laravel's sqlite default, which is an install not configured yet.
     * The installer therefore leaves DB_CONNECTION unset until its database step writes the DB_* keys.
     */
    public function configured(): bool
    {
        return in_array(config('database.connections.'.config('database.default').'.driver'), ['mariadb', 'mysql'], true);
    }
}
