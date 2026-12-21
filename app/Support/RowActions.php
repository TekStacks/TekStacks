<?php

namespace App\Support;

use App\Filament\Action;

final class RowActions
{
    /**
     * @param  list<Action>  $actions
     * @return list<Action>
     */
    public static function icons(array $actions): array
    {
        return array_map(fn (Action $action) => $action->iconButton()->tooltip(fn (Action $action) => $action->getLabel()), $actions);
    }
}
