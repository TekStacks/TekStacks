<?php

namespace App\Auth\Devices;

use App\Audit\Audit;
use App\Auth\SignIn\SecurityMail;
use App\Models\User;
use App\Notifications\Auth\PasswordSignInPaused;
use Illuminate\Support\Facades\Password;

/**
 * Pausing password sign in until a reset: `ceiling` after too many wrong passwords from unknown
 * browsers refuses unknown browsers only; `owner` from the kill switch refuses every browser. Passkeys are
 * never affected. A completed reset lifts it.
 */
final class PasswordSuspension
{
    public function __construct(private readonly SecurityMail $mail) {}

    public function suspend(User $user, string $reason): bool
    {
        if ($user->password_sign_in_suspended_at !== null) {
            if ($reason === 'owner' && $user->password_sign_in_suspension_reason !== 'owner') {
                $user->forceFill(['password_sign_in_suspension_reason' => 'owner'])->saveQuietly();
            }

            return false;
        }

        $user->forceFill(['password_sign_in_suspended_at' => now(), 'password_sign_in_suspension_reason' => $reason])->saveQuietly();
        Audit::record('security', 'password_sign_in_suspended', $user, ['reason' => $reason]);
        if ($reason === 'ceiling') {
            $this->mail->send($user, new PasswordSignInPaused(Password::broker()->createToken($user)));
        }

        return true;
    }

    public function lift(User $user): void
    {
        if ($user->password_sign_in_suspended_at === null) {
            return;
        }
        $user->forceFill(['password_sign_in_suspended_at' => null, 'password_sign_in_suspension_reason' => null])->saveQuietly();
        Audit::record('security', 'password_sign_in_restored', $user);
    }
}
