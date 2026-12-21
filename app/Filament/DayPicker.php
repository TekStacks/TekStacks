<?php

namespace App\Filament;

use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\StateCasts\Contracts\StateCast;

/**
 * A date picker that drops a value that is not text before Filament reads it as a date, so state kept in the session
 * or sent by hand (an array) leaves the picker empty instead of failing the page.
 */
class DayPicker extends DatePicker
{
    public function getDefaultStateCasts(): array
    {
        return [
            new class implements StateCast
            {
                public function get(mixed $state): mixed
                {
                    return $state;
                }

                public function set(mixed $state): mixed
                {
                    return is_string($state) ? $state : null;
                }
            },
            ...parent::getDefaultStateCasts(),
        ];
    }
}
