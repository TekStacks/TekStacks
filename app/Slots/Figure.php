<?php

namespace App\Slots;

use App\Models\Tenant;
use Closure;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * One figure a package adds to a dashboard card through the SlotRegistry, drawn after the card's own.
 *
 * A figure only hides what a person may not use: the package's routes and actions check their own permission and
 * feature.
 *
 * @api
 */
final readonly class Figure
{
    /**
     * @param  string  $label  What the figure is, such as `Widgets synced`.
     * @param  Closure(Tenant): bool  $when  Whether the company has it at all.
     * @param  Closure(Tenant): (int|string)  $value  Its value, worked out only when the card is drawn.
     * @param  string|null  $permission  The permission the signed in person must hold, such as `reports.view`.
     */
    public function __construct(
        public string $label,
        public Closure $when,
        public Closure $value,
        public ?string $permission = null,
    ) {}

    public function visibleTo(?Authorizable $user): bool
    {
        return $this->permission === null || (bool) $user?->can($this->permission);
    }
}
