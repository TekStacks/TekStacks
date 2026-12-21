<?php

namespace App\Auth\SignIn;

use App\Models\User;

/**
 * A sign in provider that links people's accounts to an account at the provider. While it is a company's only way in,
 * the company keeps at least one Admin linked to it: it cannot be turned on without one, and the last one cannot be
 * turned off or lose the Admin role.
 *
 * @api
 */
interface LinksAccounts
{
    /** Whether $user is linked to an account at this provider that it would sign in today. */
    public function isLinked(User $user): bool;
}
