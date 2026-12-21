<?php

namespace App\Auth\SignIn;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;

/** A company's active Admins linked to a sign in provider, so its only way in never leaves it without one. */
final class LinkedAdmins
{
    /** @return Collection<int, User> */
    public static function of(Tenant $tenant, LinksAccounts $provider): Collection
    {
        return $tenant->admins()->get()->filter(fn (User $admin) => $provider->isLinked($admin))->values();
    }

    /**
     * The company's only way in, when $user is the last active Admin linked to it; null when taking $user away leaves
     * another, or the only way in does not link accounts.
     */
    public static function lastFor(User $user): ?SignInProvider
    {
        $tenant = $user->tenant;
        $provider = $tenant ? app(SignInProviders::class)->onlyWayIn($tenant) : null;
        if (! $provider instanceof LinksAccounts || ! $user->isActive() || ! $provider->isLinked($user)) {
            return null;
        }
        $linked = self::of($tenant, $provider);

        return $linked->contains(fn (User $admin) => $admin->is($user)) && $linked->count() === 1 ? $provider : null;
    }

    /** Why $user cannot be turned off or lose the Admin role while $provider is the only way in. */
    public static function refusal(SignInProvider $provider): string
    {
        return "This company signs in with {$provider->label()} only, and this is its last Admin linked to {$provider->label()}. Link another Admin to {$provider->label()} first.";
    }
}
