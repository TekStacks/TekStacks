<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\User;
use App\Writes\Authorize;

/**
 * An admin cancels an email change waiting for the new address to confirm, such as one
 * TekStacks support asked for. Needs users.manage.
 */
class CancelEmailChange
{
    public function __invoke(?Actor $actor, User $user): void
    {
        Authorize::to($actor, 'users.manage');
        if ($user->pending_email === null) {
            return;
        }

        $user->forceFill(['pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null, 'pending_email_attempts' => 0, 'pending_email_by' => null])->save();
        Audit::record('user', 'email_change_cancelled', $user);
    }
}
