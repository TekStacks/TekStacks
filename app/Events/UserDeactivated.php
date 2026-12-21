<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** A user was turned off, by an Admin, a directory or anything else. Modules end what the person had open. */
class UserDeactivated
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
