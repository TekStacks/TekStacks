<?php

namespace App\Auth;

use App\Audit\Audit;
use App\Events\PermissionsRemoved;
use App\Models\Role;
use App\Models\Tenant;
use App\Writes\Authorize;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

/**
 * A company's roles. The four built in roles
 * are the defaults; Manager, Technician and Viewer can be changed and reset, and Admins can add
 * their own. The Admin role never changes, and Admin only permissions stay with it, so a company
 * cannot lock itself out and no other role can hand itself more. Every change is logged and needs
 * users.manage.
 */
class RoleManager
{
    /** @return Collection<int, Role> */
    public function roles(Tenant $tenant): Collection
    {
        return Role::where('tenant_id', $tenant->getKey())->with('permissions')->withCount('users')->get()
            ->sortBy(fn (Role $r) => [array_search($r->name, array_keys(Permissions::ROLES), true) === false ? 9 : array_search($r->name, array_keys(Permissions::ROLES), true), $r->name])
            ->values();
    }

    public function find(Tenant $tenant, string $publicId): Role
    {
        return Role::where('tenant_id', $tenant->getKey())->where('public_id', $publicId)->firstOrFail();
    }

    public function create(?Actor $actor, Tenant $tenant, string $name, ?Role $copyFrom = null): Role
    {
        Authorize::to($actor, 'users.manage');
        $name = $this->validName($tenant, $name);
        $role = Role::create(['name' => $name, 'guard_name' => 'web', 'tenant_id' => $tenant->getKey()]);
        $role->syncPermissions(Permissions::complete($copyFrom?->permissions->pluck('name')->all() ?? []));
        $this->flush();

        Audit::record('role', 'created', $role, array_filter(['role' => $name, 'copied from' => $copyFrom?->name]));

        return $role;
    }

    /** @param  list<string>  $permissions */
    public function setPermissions(?Actor $actor, Role $role, array $permissions): void
    {
        Authorize::to($actor, 'users.manage');
        $this->assertEditable($role);
        $before = $role->permissions->pluck('name')->all();
        $after = Permissions::complete($permissions);

        $role->syncPermissions($after);
        $this->flush();

        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));
        // Modules end what the role's people may no longer have, at once
        // (Connect an AI assistant ends their assistants).
        if ($removed) {
            PermissionsRemoved::dispatch($role, $removed);
        }
        if ($added || $removed) {
            Audit::record('role', 'permissions_changed', $role, array_filter([
                'role' => $role->name,
                'added' => $added ? implode(', ', $added) : null,
                'removed' => $removed ? implode(', ', $removed) : null,
            ]));
        }
    }

    public function reset(?Actor $actor, Role $role): void
    {
        Authorize::to($actor, 'users.manage');
        abort_unless($role->isBuiltIn(), 422);
        $this->setPermissions($actor, $role, Permissions::roles()[$role->name]);
    }

    public function rename(?Actor $actor, Role $role, string $name): void
    {
        Authorize::to($actor, 'users.manage');
        $this->assertEditable($role);
        abort_if($role->isBuiltIn(), 422, 'Built in roles keep their names.');
        $old = $role->name;
        $role->forceFill(['name' => $this->validName(Tenant::findOrFail($role->tenant_id), $name, $role)])->save();
        $this->flush();

        Audit::record('role', 'renamed', $role, ['from' => $old, 'to' => $role->name]);
    }

    public function delete(?Actor $actor, Role $role): void
    {
        Authorize::to($actor, 'users.manage');
        abort_if($role->isBuiltIn(), 422, 'Built in roles cannot be deleted.');
        if ($role->users()->count() > 0) {
            throw ValidationException::withMessages(['role' => 'Move everyone in this role to another one first.']);
        }

        $name = $role->name;
        Audit::record('role', 'deleted', null, ['role' => $name]);
        $role->delete();
        $this->flush();
    }

    private function assertEditable(Role $role): void
    {
        abort_if($role->isAdmin(), 422, 'The Admin role always has every permission.');
    }

    private function validName(Tenant $tenant, string $name, ?Role $ignore = null): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        $taken = Role::where('tenant_id', $tenant->getKey())->where('name', $name)->when($ignore, fn ($q) => $q->whereKeyNot($ignore->getKey()))->exists();

        if ($name === '' || mb_strlen($name) > 40 || $taken || strcasecmp($name, Permissions::ADMIN) === 0) {
            throw ValidationException::withMessages(['name' => $taken ? 'There is already a role with that name.' : 'Give the role a name of up to 40 characters.']);
        }

        return $name;
    }

    private function flush(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
