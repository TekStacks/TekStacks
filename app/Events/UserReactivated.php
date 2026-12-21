<?php

namespace App\Events;

use App\Auth\Actor;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deactivated user can sign in again, by a company Admin or TekStacks support. $options holds the values of the
 * fields packages added to the Reactivate modal (Slot::Reactivate), by field name; each package reads its own.
 */
class UserReactivated
{
    use Dispatchable;

    /** @param  array<string, mixed>  $options */
    public function __construct(public readonly User $user, public readonly ?Actor $by, public readonly array $options = []) {}
}
