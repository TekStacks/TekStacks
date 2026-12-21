<?php

namespace App\Policies;

use App\Models\Location;
use App\Models\User;

class LocationPolicy
{
    /** Anyone who can see equipment or employees can see what is at a site. */
    public function view(User $user, Location $location): bool
    {
        return (int) $user->tenant_id === (int) $location->tenant_id && ($user->can('assets.view') || $user->can('employees.view'));
    }
}
