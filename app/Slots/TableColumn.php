<?php

namespace App\Slots;

use Closure;
use Filament\Tables\Columns\Column;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * One column a package adds to a core table through the SlotRegistry, drawn after the table's own columns.
 *
 * A column only hides what a person may not use: the package's routes and actions check their own permission and
 * feature.
 *
 * @api
 */
final readonly class TableColumn
{
    /**
     * @param  Closure(): Column  $column  Builds the Filament column, once for each table that draws it.
     * @param  array<int|string, mixed>  $with  The relations the column reads, eager loaded as `Builder::with()`
     *                                          takes them.
     * @param  string|null  $explanation  A sentence for the page's explanation, saying what the column shows.
     * @param  string|null  $permission  The permission the signed in person must hold, such as `reports.view`.
     */
    public function __construct(
        public Closure $column,
        public array $with = [],
        public ?string $explanation = null,
        public ?string $permission = null,
    ) {}

    public function visibleTo(?Authorizable $user): bool
    {
        return $this->permission === null || (bool) $user?->can($this->permission);
    }
}
