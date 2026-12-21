<?php

namespace App\Install;

use App\Audit\Audit;
use App\Models\User;
use App\Writes\Authorize;
use Illuminate\Auth\Access\AuthorizationException;

final class SaveReleaseCheck
{
    public function __construct(private ReleaseCheck $check) {}

    public function save(User $actor, bool $on): void
    {
        Authorize::to($actor, 'settings.manage');
        if (! $this->check->offered()) {
            throw new AuthorizationException('TekStacks is kept up to date for every company.');
        }

        $was = $this->check->on();
        if ($was === $on) {
            return;
        }

        $record = InstallRecord::query()->firstOrNew();
        $record->release_check = $on;
        $record->save();

        Audit::record('release_check', 'updated', null, ['attributes' => ['on' => $on], 'old' => ['on' => $was]]);
    }
}
