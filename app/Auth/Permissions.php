<?php

namespace App\Auth;

/**
 * Every permission, and the four roles each tenant starts with. Code checks
 * permissions, never role names: a role is only a named bundle of these.
 */
final class Permissions
{
    public const ALL = [
        'assets.view',
        'assets.create',
        'assets.assign',
        'assets.update',
        'assets.dispose',
        'assets.delete',
        'reports.view',
        'employees.view',
        'employees.manage',
        'catalog.manage',
        'tags.manage',
        'audit.view',
        'users.manage',
        'settings.manage',
        'tasks.manage',
        'docs.view',
        'docs.manage',
        'files.view',
        'files.manage',
        'changes.view',
        'changes.manage',
        'changes.approve',
        'network.view',
        'network.manage',
        'services.view',
        'services.manage',
        'checklists.view',
        'checklists.manage',
        'checklists.templates',
        'licenses.view',
        'licenses.manage',
        'secrets.view',
        'secrets.manage',
        'links.manage',
        'imports.run',
        'incoming.review',
        'sources.manage',
        'lookups.remove',
    ];

    public const ADMIN = 'Admin';

    /**
     * What each permission means, as the Roles page shows it, grouped. "requires" is granted with it
     * (managing implies seeing). A permission another one requires says what it lets you see in "sees", which the
     * Roles page joins into "Includes seeing employees and equipment"; a permission whose requirement grants more than
     * seeing says so itself in "includes". Admin only ones run the company's account and
     * stay with the Admin role, so no other role can hand itself more.
     *
     * @var
     *     array<string, array<string, array{label: string, sees?: string, requires?: list<string>, includes?: string, admin_only?: bool}>>
     */
    public const DETAILS = [
        'Equipment' => [
            'assets.view' => ['label' => 'See equipment', 'sees' => 'equipment'],
            'assets.create' => ['label' => 'Add equipment', 'requires' => ['assets.view']],
            'assets.update' => ['label' => 'Edit equipment', 'requires' => ['assets.view']],
            'assets.assign' => ['label' => 'Assign, lend and check in', 'requires' => ['assets.view']],
            'assets.dispose' => ['label' => 'Dispose of equipment', 'requires' => ['assets.view']],
            'assets.delete' => ['label' => 'Delete equipment', 'requires' => ['assets.view']],
            'reports.view' => ['label' => 'See reports'],
        ],
        'Employees' => [
            'employees.view' => ['label' => 'See employees', 'sees' => 'employees'],
            'employees.manage' => ['label' => 'Add, edit and mark employees as left (never delete)', 'requires' => ['employees.view']],
        ],
        'Lists and tags' => [
            'catalog.manage' => ['label' => 'Manage statuses, locations, departments, vendors and custom fields'],
            'tags.manage' => ['label' => 'Manage tag series'],
        ],
        'Documentation' => [
            'docs.view' => ['label' => 'Read documentation', 'sees' => 'documentation'],
            'docs.manage' => ['label' => 'Write, archive and restore documentation', 'requires' => ['docs.view']],
        ],
        'Files and snippets' => [
            'files.view' => ['label' => 'See and download files', 'sees' => 'files'],
            'files.manage' => ['label' => 'Upload, edit, share and delete files', 'requires' => ['files.view']],
        ],
        'Change management' => [
            'changes.view' => ['label' => 'See changes', 'sees' => 'changes'],
            'changes.manage' => ['label' => 'Record and edit changes', 'requires' => ['changes.view']],
            'changes.approve' => ['label' => 'Approve planned changes', 'requires' => ['changes.view']],
        ],
        'Infrastructure' => [
            'network.view' => ['label' => 'See racks, circuits, subnets and virtual machines', 'sees' => 'racks, circuits, subnets and virtual machines'],
            'network.manage' => ['label' => 'Add, edit and delete racks, circuits, subnets and virtual machines', 'requires' => ['network.view']],
        ],
        'Services' => [
            'services.view' => ['label' => 'See domains, certificates, hosting and subscriptions', 'sees' => 'domains, certificates, hosting and subscriptions'],
            'services.manage' => ['label' => 'Add, edit, renew and delete them', 'requires' => ['services.view']],
        ],
        'Software and licenses' => [
            'licenses.view' => ['label' => 'See software, licenses and seats', 'sees' => 'software, licenses and seats'],
            'licenses.manage' => ['label' => 'Add and edit them, give out seats and reveal keys', 'requires' => ['licenses.view']],
        ],
        'Checklists' => [
            'checklists.view' => ['label' => 'See checklists', 'sees' => 'checklists'],
            'checklists.manage' => ['label' => 'Start checklists and tick their steps', 'requires' => ['checklists.view']],
            'checklists.templates' => ['label' => 'Edit checklist templates', 'requires' => ['checklists.view']],
        ],
        // Separate: adding or replacing a secret does not need reading one.
        'Vault' => [
            'secrets.view' => ['label' => 'See secrets and config backups'],
            'secrets.manage' => ['label' => 'Add, edit and delete secrets and config backups'],
        ],
        'Tasks' => [
            'tasks.manage' => ['label' => 'Use tasks'],
        ],
        // Everyone who can see the company sees its links.
        'Links' => [
            'links.manage' => ['label' => 'Add, edit and archive links'],
        ],
        'Imports' => [
            'imports.run' => ['label' => 'Import spreadsheets', 'requires' => ['incoming.review'], 'includes' => 'Includes applying and rejecting incoming updates'],
            'incoming.review' => ['label' => 'Apply and reject incoming updates', 'sees' => 'incoming updates'],
            'sources.manage' => ['label' => 'Manage sources'],
        ],
        'Administration' => [
            'users.manage' => ['label' => 'Manage users and roles', 'admin_only' => true],
            'settings.manage' => ['label' => 'Company settings and storage', 'admin_only' => true],
            'audit.view' => ['label' => 'See the activity log', 'admin_only' => true],
            'lookups.remove' => ['label' => 'Remove lookups from lookup history', 'admin_only' => true],
        ],
    ];

    /**
     * Every permission: the core's and those packages registered (PermissionRegistry).
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return array_values(array_unique([...self::ALL, ...array_keys(collect(self::registry()->details())->collapse()->all())]));
    }

    /**
     * DETAILS with what packages registered, Administration last. A registered permission the core also has replaces
     * the core's details.
     *
     * @return
     *     array<string, array<string, array{label: string, sees?: string, requires?: list<string>, includes?: string, admin_only?: bool}>>
     */
    public static function details(): array
    {
        $details = self::DETAILS;
        foreach (self::registry()->details() as $group => $permissions) {
            $details[$group] = [...$details[$group] ?? [], ...$permissions];
        }
        $administration = $details['Administration'];
        unset($details['Administration']);

        return [...$details, 'Administration' => $administration];
    }

    /**
     * ROLES with what packages registered for each built in role; Admin holds every permission.
     *
     * @return array<string, list<string>>
     */
    public static function roles(): array
    {
        $added = self::registry()->roles();

        return collect(self::ROLES)->map(fn (array $permissions, string $role) => $role === self::ADMIN
            ? self::all()
            : array_values(array_unique([...$permissions, ...$added[$role] ?? []])))->all();
    }

    private static function registry(): PermissionRegistry
    {
        return app(PermissionRegistry::class);
    }

    /** @return list<string> */
    public static function adminOnly(): array
    {
        return collect(self::details())->flatMap(fn ($group) => array_keys(array_filter($group, fn ($p) => $p['admin_only'] ?? false)))->values()->all();
    }

    /**
     * A chosen set with what each one requires added, Admin only and unknown ones removed.
     *
     * @param  list<string>  $chosen
     * @return list<string>
     */
    public static function complete(array $chosen): array
    {
        return self::completeFrom(self::details(), $chosen);
    }

    /**
     * complete() over a given details map. Requires are followed first and Admin only and unknown ones removed last,
     * so a permission that requires an Admin only one never brings it back in.
     *
     * @param
     *     array<string, array<string, array{label: string, sees?: string, requires?: list<string>, includes?: string, admin_only?: bool}>>
     *      $details
     * @param  list<string>  $chosen
     * @return list<string>
     */
    public static function completeFrom(array $details, array $chosen): array
    {
        $details = collect($details)->collapse();
        $set = collect($chosen)->unique()->values()->all();

        // Followed through: what each one requires, and what that requires in turn.
        for ($i = 0; $i < count($set); $i++) {
            foreach ($details[$set[$i]]['requires'] ?? [] as $needed) {
                in_array($needed, $set, true) || $set[] = $needed;
            }
        }

        return collect($set)->filter(fn ($p) => $details->has($p) && ! ($details[$p]['admin_only'] ?? false))->sort()->values()->all();
    }

    /**
     * What a permission needs granted with it: the dependency map is each permission's "requires" in DETAILS, so a new
     * permission declares its own. Sorted.
     *
     * @return list<string>
     */
    public static function requires(string $permission): array
    {
        $needed = collect(self::details())->collapse()[$permission]['requires'] ?? [];
        sort($needed);

        return $needed;
    }

    /**
     * How the Roles page says what a permission brings: "Includes seeing them", or "Includes seeing employees and
     * equipment".
     */
    public static function includes(string $permission): ?string
    {
        return self::includesFrom(self::details(), $permission);
    }

    /**
     * includes() over a given details map: the permission's own "includes" wording when it has one, else each
     * required permission's "sees" phrase joined, never its label.
     *
     * @param
     *     array<string, array<string, array{label: string, sees?: string, requires?: list<string>, includes?: string, admin_only?: bool}>>
     *      $details
     */
    public static function includesFrom(array $details, string $permission): ?string
    {
        $all = collect($details)->collapse();
        $needed = $all[$permission]['requires'] ?? [];
        if ($needed === []) {
            return null;
        }
        if (isset($all[$permission]['includes'])) {
            return $all[$permission]['includes'];
        }
        $group = collect($details)->search(fn ($g) => isset($g[$permission]));
        if (collect($needed)->every(fn ($p) => isset($details[$group][$p]))) {
            return 'Includes seeing them';
        }

        return 'Includes seeing '.collect($needed)->map(fn ($p) => $all[$p]['sees'])->join(', ', ' and ');
    }

    /**
     * Why the Roles page keeps a permission ticked: "Needed by Edit equipment", naming
     * each chosen permission that requires it directly. Null when none does.
     *
     * @param  list<string>  $chosen
     */
    public static function neededBy(string $permission, array $chosen): ?string
    {
        $dependents = collect(self::details())->collapse()
            ->filter(fn ($p, $name) => in_array($name, $chosen, true) && in_array($permission, $p['requires'] ?? [], true));

        return $dependents->isEmpty() ? null : 'Needed by '.$dependents->pluck('label')->join(', ', ' and ');
    }

    /** @var array<string, list<string>> */
    public const ROLES = [
        self::ADMIN => self::ALL,
        'Manager' => [
            'assets.view', 'assets.create', 'assets.assign', 'assets.update', 'assets.dispose', 'assets.delete',
            'reports.view', 'employees.view', 'employees.manage', 'catalog.manage', 'tags.manage',
            'tasks.manage', 'docs.view', 'docs.manage', 'files.view', 'files.manage', 'changes.view', 'changes.manage', 'changes.approve',
            'network.view', 'network.manage', 'services.view', 'services.manage',
            'checklists.view', 'checklists.manage', 'checklists.templates', 'licenses.view', 'licenses.manage', 'secrets.view', 'secrets.manage',
            'links.manage', 'imports.run', 'incoming.review',
        ],
        'Technician' => [
            'assets.view', 'assets.create', 'assets.assign', 'reports.view', 'employees.view', 'employees.manage', 'catalog.manage', 'tasks.manage', 'docs.view', 'docs.manage', 'files.view', 'files.manage', 'changes.view', 'changes.manage',
            'network.view', 'network.manage', 'services.view', 'services.manage', 'checklists.view', 'checklists.manage', 'licenses.view', 'licenses.manage',
            'secrets.view', 'secrets.manage', 'links.manage', 'imports.run', 'incoming.review',
        ],
        'Viewer' => [
            'assets.view', 'reports.view', 'employees.view', 'docs.view', 'files.view', 'changes.view', 'network.view', 'services.view', 'checklists.view', 'licenses.view',
        ],
    ];
}
