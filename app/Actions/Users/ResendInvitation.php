<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Models\User;
use App\Notifications\UserInvited;
use LogicException;

/** Emails a pending invitation again. Needs users.manage. */
class ResendInvitation
{
    use ManagesOtherUsers;

    public function __invoke(User $by, User $user): void
    {
        self::authorizeBy($by, $user);
        if (! $user->isInvitationPending()) {
            throw new LogicException('That user has already accepted their invitation.');
        }

        // A mailed link carries no secret: clearing the hash lets it in and voids every join link copied while mail was off.
        $user->forceFill(['invitation_link_hash' => null])->save();
        $user->notify(new UserInvited($by));
        Audit::record('user', 'invitation_resent', $user);
    }
}
