<?php

namespace App\Install;

use App\Backup\RestoreBackup;
use App\Backup\RestoreFailed;
use App\Backup\RestoreRefused;

/**
 * The installer's restore: restores an uploaded tekstacks:backup archive and closes the installer. It checks no
 * permission: the install token gate is what lets anyone reach it, so every route to it sits behind
 * EnsureInstallUnlocked. A sealed install is refused, since restoring over a live one is for a terminal only.
 */
class FinishRestore
{
    public function __construct(private readonly RestoreBackup $restore, private readonly CloseInstaller $close) {}

    /**
     * @return list<string> What the self-hoster still has to know once it is restored.
     *
     * @throws RestoreRefused When the archive or this install cannot take the restore. Nothing was changed.
     * @throws RestoreFailed When a step failed after the restore started.
     */
    public function __invoke(string $archive): array
    {
        $notes = ($this->restore)($archive, fn () => throw new RestoreRefused('This install is already set up. Restore over it from a terminal with php artisan tekstacks:restore.'));

        ($this->close)();

        return $notes;
    }
}
