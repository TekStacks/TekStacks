<?php

namespace App\Billing;

use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

/**
 * Every seat is filled. A validation error for anything that only shows text; a screen catches it and shows
 * sentence() with "click here to do that" linking to the seat change on Billing.
 */
class SeatsFull extends ValidationException
{
    public readonly int $nextSeat;

    public static function at(int $seats, string $field = 'email'): self
    {
        $exception = self::withMessages([$field => 'In order to add '.self::nth($seats + 1).' person, you must add a team member to your plan on the Billing page.']);
        $exception->nextSeat = $seats + 1;

        return $exception;
    }

    /**
     * The message up to its link: "In order to invite an 11th person, you must add a team member to your plan". $verb:
     * invite, or turn on.
     */
    public function sentence(string $verb): string
    {
        return "In order to {$verb} ".self::nth($this->nextSeat).' person, you must add a team member to your plan';
    }

    /** "an 11th", "a 12th", "an 8th". */
    public static function nth(int $n): string
    {
        $an = str_starts_with((string) $n, '8') || in_array($n, [11, 18], true) || preg_match('/^1[18]\d{3}$/', (string) $n);

        return ($an ? 'an ' : 'a ').Number::ordinal($n);
    }
}
