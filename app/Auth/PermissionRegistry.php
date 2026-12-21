<?php

namespace App\Auth;

/**
 * Permissions packages add, each in a Roles page group with its details, and the built in roles that start with it.
 * Admin holds every permission. A package adds them from its service provider's boot():
 *
 *     $this->app->make(PermissionRegistry::class)->add('Widgets', 'widgets.use', ['label' => 'Use widgets'], roles: ['Manager']);
 *
 * The package's own migration creates the permission and gives it to existing roles; registering it makes the core
 * know it: the Roles page lists it, a new company's roles start with it, and resetting a built in role restores it.
 * Permissions::all(), details() and roles() read it.
 *
 * @api
 */
final class PermissionRegistry
{
    /**
     * @var
     * array<string, array<string, array{label: string, sees?: string, requires?: list<string>, admin_only?: bool}>>
     */
    private array $details = [];

    /** @var array<string, list<string>> */
    private array $roles = [];

    /**
     * Adding a permission the core has replaces its details, such as a label naming the package's feature.
     *
     * @param  array{label: string, sees?: string, requires?: list<string>, admin_only?: bool}  $details  as in
     *                                                                                                    Permissions::DETAILS
     * @param  list<string>  $roles  the built in roles besides Admin that start with it
     */
    public function add(string $group, string $permission, array $details, array $roles = []): static
    {
        $this->details[$group][$permission] = $details;
        foreach ($roles as $role) {
            in_array($permission, $this->roles[$role] ?? [], true) || $this->roles[$role][] = $permission;
        }

        return $this;
    }

    /**
     * @return
     * array<string, array<string, array{label: string, sees?: string, requires?: list<string>, admin_only?: bool}>>
     */
    public function details(): array
    {
        return $this->details;
    }

    /** @return array<string, list<string>> each built in role's registered permissions */
    public function roles(): array
    {
        return $this->roles;
    }
}
