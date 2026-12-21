<?php

namespace App\Models;

use App\Audit\Audited;
use App\Auth\Permissions;
use App\Models\Concerns\HasPublicId;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A company's role (laravel-permission, teams on tenant_id), with an opaque id for the Roles page.
 * The four built in roles are the defaults; Admins can change all but Admin and add their own.
 */
class Role extends SpatieRole
{
    use Audited;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'rol';

    public function isBuiltIn(): bool
    {
        return array_key_exists($this->name, Permissions::ROLES);
    }

    public function isAdmin(): bool
    {
        return $this->name === Permissions::ADMIN;
    }
}
