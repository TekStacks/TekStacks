<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Models\User;
use App\Notifications\UserInvited;
use App\Support\LinkToken;
use Illuminate\Support\Str;
use LogicException;

/**
 * A pending invitee's one-time join link, for an install with its mail off: the same link token the
 * invitation mail carries, lasting as long, plus a secret whose hash is kept, so the newest link voids every one
 * before it. The link is returned to be shown once and is stored nowhere. Needs users.manage.
 */
class MakeInvitationLink
{
    use ManagesOtherUsers;

    public function __invoke(User $by, User $user): string
    {
        self::authorizeBy($by, $user);
        if (! $user->isActive() || ! $user->isInvitationPending()) {
            throw new LogicException('That user has no pending invitation.');
        }

        $secret = Str::random(40);
        $user->forceFill(['invitation_link_hash' => hash('sha256', $secret)])->save();
        Audit::record('user', 'invitation_link_made', $user);

        return $user->tenant->route('invitation.accept', [
            'token' => LinkToken::for(LinkToken::INVITATION, $user, now()->addDays(UserInvited::VALID_DAYS), $secret),
        ]);
    }
}
