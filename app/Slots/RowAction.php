<?php

namespace App\Slots;

use App\Filament\Action;
use Closure;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * One row action a package adds to a core table through the SlotRegistry. On the Users table it is drawn after the
 * actions that change a person and before Deactivate, as an icon like every row action.
 *
 * A row action only hides what a person may not use: the package's routes and actions check their own permission and
 * feature.
 *
 * @api
 */
final readonly class RowAction
{
    /**
     * @param  Closure(): Action  $action  Builds the action (always App\Filament\Action), once for each table that draws it.
     * @param  array<int|string, mixed>  $with  The relations the action reads, eager loaded as `Builder::with()`
     *                                          takes them.
     * @param  string|null  $permission  The permission the signed in person must hold, such as `reports.view`.
     */
    public function __construct(
        public Closure $action,
        public array $with = [],
        public ?string $permission = null,
    ) {}

    public function visibleTo(?Authorizable $user): bool
    {
        return $this->permission === null || (bool) $user?->can($this->permission);
    }
}
