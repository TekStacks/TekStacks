<?php

namespace App\Policies;

use App\Models\Asset;
use App\Models\User;

/**
 * Permissions, never role names. The asset is already limited to the user's
 * tenant by its scope; checking it here again is the second lock.
 */
class AssetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('assets.view');
    }

    public function view(User $user, Asset $asset): bool
    {
        return $this->sameTenant($user, $asset) && $user->can('assets.view');
    }

    public function create(User $user): bool
    {
        return $user->can('assets.create');
    }

    public function update(User $user, Asset $asset): bool
    {
        return $this->sameTenant($user, $asset) && ! $asset->isDisposed() && $user->can('assets.update');
    }

    public function assign(User $user, Asset $asset): bool
    {
        return $this->sameTenant($user, $asset) && ! $asset->isDisposed() && $user->can('assets.assign');
    }

    public function dispose(User $user, Asset $asset): bool
    {
        return $this->sameTenant($user, $asset) && ! $asset->isDisposed() && $user->can('assets.dispose');
    }

    public function delete(User $user, Asset $asset): bool
    {
        return $this->sameTenant($user, $asset) && $user->can('assets.delete');
    }

    private function sameTenant(User $user, Asset $asset): bool
    {
        return (int) $user->tenant_id === (int) $asset->tenant_id;
    }
}
