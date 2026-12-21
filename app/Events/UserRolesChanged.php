<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** A user's roles were replaced, so they may have lost permissions. Modules end what they may no longer have. */
class UserRolesChanged
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
