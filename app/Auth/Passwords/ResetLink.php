<?php

namespace App\Auth\Passwords;

use App\Models\User;
use App\Support\LinkToken;

/**
 * The emailed link to choose a new password: one LinkToken on the person's company host, carrying the broker token.
 *
 * @api
 */
class ResetLink
{
    public static function url(User $user, #[\SensitiveParameter] string $token): string
    {
        return $user->tenant->route('password.reset', [
            'token' => LinkToken::for(LinkToken::RESET_PASSWORD, $user, now()->addMinutes(self::minutes()), $token),
        ]);
    }

    /** Minutes a reset link stays valid. */
    public static function minutes(): int
    {
        return (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');
    }
}
