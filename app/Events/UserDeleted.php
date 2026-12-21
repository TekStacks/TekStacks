<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** A user was deleted. Modules remove what was still issued to them. */
class UserDeleted
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
