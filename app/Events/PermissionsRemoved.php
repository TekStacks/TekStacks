<?php

namespace App\Events;

use App\Models\Role;
use Illuminate\Foundation\Events\Dispatchable;

/** Permissions were taken from a role. Modules end what its people may no longer have. */
class PermissionsRemoved
{
    use Dispatchable;

    /** @param  list<string>  $permissions  the names removed */
    public function __construct(public readonly Role $role, public readonly array $permissions) {}
}
