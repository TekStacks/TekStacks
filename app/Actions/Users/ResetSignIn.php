<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Auth\SignIn\SecurityMail;
use App\Models\User;
use App\Notifications\Security\SecurityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * For someone locked out by a lost phone: an admin who just confirmed it is them clears
 * the person's authenticator app, recovery codes and passkeys, and signs out their sessions. They sign in
 * with their password and set things up again. They are emailed, or told in their Inbox with mail off.
 */
class ResetSignIn
{
    use ManagesOtherUsers;

    public function __construct(private readonly SecurityMail $mail) {}

    public function __invoke(?Actor $by, User $user): void
    {
        $this->ensureMayManage($by, $user);

        $passkeys = DB::transaction(function () use ($user) {
            $count = $user->passkeys()->count();
            $user->passkeys()->delete();
            $user->forceFill([
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
                'session_generation' => (int) $user->newQueryWithoutScopes()->whereKey($user->getKey())->value('session_generation') + 1,
                'remember_token' => Str::random(60),
            ])->save();

            return $count;
        });

        Audit::record('security', 'sign_in_reset', $user, ['passkeys removed' => $passkeys]);
        $this->mail->send($user, new SecurityNotice('Your sign in was reset', 'An administrator removed your authenticator app and passkeys and signed you out everywhere. Sign in with your password, then set them up again on your Security page.', 'If you did not expect this, contact your administrator.'));
    }
}
