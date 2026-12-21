<?php

namespace App\Install;

use App\Audit\Audit;
use App\Models\User;
use App\Writes\Authorize;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

final class DismissReleaseNotice
{
    public function __construct(private ReleaseCheck $check) {}

    public function dismiss(User $actor, string $version): void
    {
        Authorize::to($actor, 'settings.manage');
        if (! $this->check->offered()) {
            throw new AuthorizationException('TekStacks is kept up to date for every company.');
        }
        if (! preg_match('/\A\d{1,6}\.\d{1,6}\.\d{1,6}\z/', $version)) {
            throw new InvalidArgumentException('That is not a TekStacks version.');
        }

        $record = InstallRecord::query()->firstOrNew();
        if ($record->dismissed_version === $version) {
            return;
        }
        $record->dismissed_version = $version;
        $record->save();

        Audit::record('release_check', 'dismissed', null, ['version' => $version]);
    }
}
