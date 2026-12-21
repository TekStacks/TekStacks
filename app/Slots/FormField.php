<?php

namespace App\Slots;

use Closure;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;

/**
 * One field a package adds to a core modal through the SlotRegistry, drawn after the modal's own fields. Its value
 * reaches the package with the write, as the slot says: on Slot::Reactivate, in UserReactivated's options.
 *
 * A field only hides what a person may not use: the package's routes and actions check their own permission and
 * feature.
 *
 * @api
 */
final readonly class FormField
{
    /**
     * @param  Closure(Model): ?Component  $field  Builds the field for the record the modal is about, or null when it
     *                                             does not apply to them.
     * @param  string|null  $permission  The permission the signed in person must hold, such as `reports.view`.
     */
    public function __construct(
        public Closure $field,
        public ?string $permission = null,
    ) {}

    public function visibleTo(?Authorizable $user): bool
    {
        return $this->permission === null || (bool) $user?->can($this->permission);
    }
}
