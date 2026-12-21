<?php

namespace App\Install;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The install state's one row (`install_state`). Install wide, so it belongs to no company and carries no public id:
 * nothing a company, its people or the API can reach addresses it. Read it through InstallState and write it through
 * RecordInstallState, never directly; the nightly backup switch is read through NightlyBackup and written through
 * SaveNightlyBackup.
 *
 * @property Carbon|null $sealed_at
 * @property string|null $version
 * @property bool $nightly_backup
 * @property bool $release_check
 * @property string|null $latest_version
 * @property string|null $dismissed_version
 */
class InstallRecord extends Model
{
    protected $table = 'install_state';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sealed_at' => 'datetime', 'nightly_backup' => 'boolean', 'release_check' => 'boolean'];
    }
}
