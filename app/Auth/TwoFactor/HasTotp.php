<?php

namespace App\Auth\TwoFactor;

/** For accounts that can enroll an authenticator app: company users and platform admins. */
trait HasTotp
{
    /** On only when a secret is set and was confirmed with a code. */
    public function hasEnabledTotp(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }
}
