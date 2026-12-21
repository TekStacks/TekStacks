<?php

namespace App\Livewire;

use App\Actions\Fortify\PasswordValidationRules;
use App\Actions\Users\AcceptInvitation as AcceptInvitationAction;
use App\Auth\SignIn\SignInGate;
use App\Auth\SignIn\SignInMethod;
use App\Auth\SignIn\SignInProviders;
use App\Models\User;
use App\Support\LinkToken;
use App\Tenancy\Tenancy;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The page an invitation link opens. The link carries one opaque token and
 * only works on the user's own tenant host; setting a password proves the inbox, so the
 * email is verified at the same time.
 */
#[Layout('layouts::app')]
#[Title('Accept invitation')]
class AcceptInvitation extends Component
{
    use PasswordValidationRules;

    #[Locked]
    public string $userId;

    /** The address the invitation was opened for: an Admin who corrects it meanwhile ends this page. */
    #[Locked]
    public string $invitedEmail = '';

    public string $name = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** The link's secret, if it carries one: a newer copied link voids this page too. */
    #[Locked]
    public ?string $linkSecret = null;

    public function mount(string $token): void
    {
        // The tenant scope applies, so a token for another company's user finds nobody.
        $user = LinkToken::user(LinkToken::INVITATION, $token) ?? abort(403, 'This invitation link is not valid or has expired.');
        $this->linkSecret = LinkToken::read(LinkToken::INVITATION, $token)['secret'];
        abort_unless($user->isInvitationPending() && $user->isActive(), 410, 'This invitation has already been used or withdrawn.');
        abort_unless($user->invitationLinkIsCurrent($this->linkSecret), 403, 'This invitation link is not valid or has expired.');

        // With a sign in provider as the only way in, nobody sets a password: they sign in with it
        // and the invitation is matched to them there.
        if ($only = app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant())) {
            $this->redirectRoute($only->signInRoute());

            return;
        }

        $this->userId = $user->public_id;
        $this->invitedEmail = $user->email;
        $this->name = $user->name;
    }

    public function accept(AcceptInvitationAction $accept)
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ]);

        $user = User::where('public_id', $this->userId)->firstOrFail();
        abort_unless($user->isInvitationPending() && $user->isActive() && strtolower($user->email) === strtolower($this->invitedEmail) && $user->invitationLinkIsCurrent($this->linkSecret), 410, 'This invitation has changed. Open the newest invitation link.');
        if ($only = app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant())) {
            abort(403, "This company signs in with {$only->label()}.");
        }

        $accept($user, $this->invitedEmail, ['name' => $this->name, 'password' => $this->password, 'password_confirmation' => $this->password_confirmation]);

        // A new account, so no second step.
        app(SignInGate::class)->start($user, 'web', SignInMethod::signup());

        return redirect()->route('tenant.home');
    }

    public function render()
    {
        return view('livewire.accept-invitation', ['user' => User::where('public_id', $this->userId)->first()]);
    }
}
