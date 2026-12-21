<?php

namespace App\Actions\Users;

use App\Actions\Fortify\PasswordValidationRules;
use App\Audit\Audit;
use App\Auth\SignIn\SignInProviders;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The invited person accepts their invitation: their name and a password. No
 * permission applies: the invitation link is the proof, checked by the caller. Signing them in is the caller's too.
 */
class AcceptInvitation
{
    use PasswordValidationRules;

    /** @param  array{name?: string, password?: string, password_confirmation?: string}  $input */
    public function __invoke(User $user, string $invitedEmail, array $input): void
    {
        validator($input, ['name' => ['required', 'string', 'max:255'], 'password' => $this->passwordRules()])->validate();
        if (! $user->isInvitationPending() || ! $user->isActive() || strtolower($user->email) !== strtolower($invitedEmail)) {
            throw new Conflict('This invitation has changed. Open the newest invitation email.');
        }
        if ($only = app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant())) {
            throw new AuthorizationException("This company signs in with {$only->label()}.");
        }

        $user->forceFill([
            'name' => trim($input['name']),
            'password' => $input['password'],
            'email_verified_at' => now(),
            'invitation_link_hash' => null,
        ])->save();

        Audit::record('user', 'invitation_accepted', $user);
    }
}
