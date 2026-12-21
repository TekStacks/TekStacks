<?php

namespace App\Accounts;

use App\Models\Tenant;
use App\Models\User;

/** The self-hosted edition's account status: the company is always active and nothing is announced. */
final class CommunityAccountStatus implements AccountStatus
{
    public function state(Tenant $tenant): AccountState
    {
        return AccountState::Active;
    }

    public function banner(Tenant $tenant, User $user): ?AccountBanner
    {
        return null;
    }

    public function pausedNotice(?Tenant $tenant): array
    {
        return ['title' => 'This company is paused', 'message' => 'Ask an Admin to unlock it.'];
    }

    public function paying(Tenant $tenant): bool
    {
        return false;
    }
}
