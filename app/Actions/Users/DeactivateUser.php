<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Auth\SignIn\LinkedAdmins;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Stops a user signing in and ends every session they have, at once. The row
 * stays, so the audit trail and their equipment history keep their name. Needs users.manage.
 */
class DeactivateUser
{
    use ManagesOtherUsers;

    public function __invoke(?Actor $by, User $user): void
    {
        self::authorizeBy($by, $user);
        if ($by instanceof User && $user->is($by)) {
            throw ValidationException::withMessages(['user' => 'You cannot deactivate yourself.']);
        }

        if ($user->isLastActiveAdmin()) {
            throw ValidationException::withMessages(['user' => 'The company needs at least one active Admin. Make someone else an Admin first.']);
        }
        if ($only = LinkedAdmins::lastFor($user)) {
            throw ValidationException::withMessages(['user' => LinkedAdmins::refusal($only)]);
        }

        self::endAccess($user);
    }

    /**
     * Turns the account off and ends every one of its sessions. Bumping the session generation ends them
     * on their next request (CheckSessionGeneration); deleting session rows by user id would also sign out
     * a platform admin with the same number, since both guards share the sessions table. An email change still
     * waiting is cancelled too, so its link cannot later overwrite a released email.
     */
    public static function endAccess(User $user): void
    {
        $user->forceFill(['deactivated_at' => now(), 'remember_token' => null, 'session_generation' => (int) $user->session_generation + 1])->save();
        Audit::record('user', 'sessions_ended', $user);
        if ($user->pending_email !== null) {
            $user->forceFill(['pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null, 'pending_email_attempts' => 0, 'pending_email_by' => null])->save();
            Audit::record('user', 'email_change_cancelled', $user);
        }
    }
}
