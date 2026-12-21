<?php

namespace App\Accounts;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

/**
 * The one place a company's account status is decided: whether it is usable, held, pending, paused, and which banner
 * to show. The middleware, API and assistant guards, the layout, the sidebar and the device library ask it, never a
 * billing column; the platform admin asks it whether a company is still paying.
 * The core's default is the community edition: always active, no banner. tekstacks.com binds billing's from a package.
 */
#[Bind(CommunityAccountStatus::class)]
interface AccountStatus
{
    public function state(Tenant $tenant): AccountState;

    /** The banner for $user, or null for none. */
    public function banner(Tenant $tenant, User $user): ?AccountBanner;

    /**
     * What the paused page says, for $tenant or for no company at all.
     *
     * @return array{title: string, message: string}
     */
    public function pausedNotice(?Tenant $tenant): array;

    /** Whether the company pays for a subscription still in force, which must be cancelled before it is deleted. */
    public function paying(Tenant $tenant): bool;
}
