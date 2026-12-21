<?php

namespace App\Actions\Fortify;

use App\Auth\Devices\PasswordSuspension;
use App\Auth\SignIn\LoginThrottle;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        // A reset signs out every session and remembered browser, so whoever took the old password is out too.
        $user->forceFill([
            'password' => Hash::make($input['password']),
            'session_generation' => (int) $user->session_generation + 1,
            'remember_token' => Str::random(60),
        ])->save();

        // A completed reset lifts a paused password sign in and the account ceiling.
        app(PasswordSuspension::class)->lift($user);
        app(LoginThrottle::class)->clearAccount('web:'.$user->tenant_id, $user);
    }
}
