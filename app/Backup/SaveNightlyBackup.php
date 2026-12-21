<?php

namespace App\Backup;

use App\Audit\Audit;
use App\Install\InstallRecord;
use App\Models\User;
use App\Writes\Authorize;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Turns the nightly backup (NightlyBackup) on or off. Needs `settings.manage`
 * and the switch offered, and is audited when it changes anything.
 */
final class SaveNightlyBackup
{
    public function __construct(private NightlyBackup $nightly) {}

    public function save(User $actor, bool $on): void
    {
        Authorize::to($actor, 'settings.manage');
        if (! $this->nightly->offered()) {
            throw new AuthorizationException('Backups are run by TekStacks for every company.');
        }

        $was = $this->nightly->on();
        if ($was === $on) {
            return;
        }

        $record = InstallRecord::query()->firstOrNew();
        $record->nightly_backup = $on;
        $record->save();

        Audit::record('backup_settings', 'updated', null, ['attributes' => ['nightly' => $on], 'old' => ['nightly' => $was]]);
    }
}
