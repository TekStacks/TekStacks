<?php

namespace App\Install;

use App\Audit\Audit;
use App\Modules\CoreVersion;

/**
 * The one class that writes the install state. Every write is audited as an install wide entry (no company),
 * attributed to whoever is acting: the signed in person, or the system for a migration or a command.
 *
 * seal() and unseal() check no permission: call seal() only behind the install token gate, and unseal() only after the
 * company name is typed back in a terminal.
 */
class RecordInstallState
{
    public function __construct(private readonly CoreVersion $core) {}

    /** Seals the install at the running version. Sealing again keeps the first seal time and records the version. */
    public function seal(): InstallRecord
    {
        $record = InstallRecord::query()->firstOrNew();
        $record->sealed_at ??= now();
        $record->version = $this->core->version;
        $record->save();

        Audit::record('install', 'sealed', $record, ['version' => $record->version]);

        return $record;
    }

    public function migrated(): void
    {
        $record = InstallRecord::query()->firstOrNew();
        if ($record->exists && $record->version === $this->core->version) {
            return;
        }

        $from = $record->version;
        $record->version = $this->core->version;
        $record->save();

        Audit::record('install', 'migrated', $record, ['from' => $from, 'to' => $record->version]);
    }

    /** Unseals the install, reopening the installer. The seal time is cleared; the version stays. */
    public function unseal(): void
    {
        $record = InstallRecord::query()->whereNotNull('sealed_at')->first();
        if ($record === null) {
            return;
        }

        $record->sealed_at = null;
        $record->save();

        Audit::record('install', 'unsealed', $record, ['version' => $record->version]);
    }
}
