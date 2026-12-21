<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Auth\SignIn\SignInProviders;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/** Emails a person a password reset link at an admin's request. The admin never sets or sees a password. */
class SendPasswordReset
{
    use ManagesOtherUsers;

    public function __invoke(?Actor $by, User $user): void
    {
        $this->ensureMayManage($by, $user);
        if ($only = app(SignInProviders::class)->onlyWayIn($user->tenant)) {
            throw ValidationException::withMessages(['user' => "This company signs in with {$only->label()} only, so passwords are not used."]);
        }

        // Straight to the person rather than a lookup by email, which only finds them inside their company.
        $tokens = Password::broker()->getRepository();
        if ($tokens->recentlyCreatedToken($user)) {
            throw ValidationException::withMessages(['user' => 'A reset link was sent a moment ago. Try again in a minute.']);
        }
        $user->sendPasswordResetNotification($tokens->create($user));
        Audit::record('user', 'password_reset_sent', $user);
    }
}
