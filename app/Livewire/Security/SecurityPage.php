<?php

namespace App\Livewire\Security;

use App\Actions\Fortify\PasswordValidationRules;
use App\Audit\Audit;
use App\Auth\Devices\KnownDevices;
use App\Auth\Oidc\OidcAccounts;
use App\Auth\Oidc\OidcProvider;
use App\Auth\OwnAccount;
use App\Auth\PasskeyRejected;
use App\Auth\Passkeys;
use App\Auth\SignIn\SecurityMail;
use App\Auth\SignIn\SignInGate;
use App\Auth\SignIn\SignInProvider;
use App\Auth\SignIn\SignInProviders;
use App\Auth\StepUp;
use App\Auth\TwoFactor\RecoveryCodes;
use App\Auth\TwoFactor\TwoFactorManager;
use App\Filament\Action;
use App\Mail\MailSwitch;
use App\Models\KnownDevice;
use App\Models\User;
use App\Notifications\Security\SecurityNotice;
use App\Slots\Slot;
use App\Slots\SlotRegistry;
use App\Support\UserAgent;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Your profile and sign in security, for company users and platform admins
 * alike (each side extends it with its guard and layout): name, password,
 * the authenticator app with recovery codes, and signed in sessions. Every
 * change to a credential asks for the password first (step up).
 */
abstract class SecurityPage extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** New recovery codes, after a confirmation modal, through the same step up as every guarded change. */
    public function regenerateCodesAction(): Action
    {
        return Action::make('regenerateCodes')->label('Make new recovery codes')->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Make new recovery codes?')
            ->modalDescription('Your current recovery codes stop working at once, and the new ones are shown only once.')
            ->modalSubmitActionLabel('Make new codes')
            ->action(fn () => $this->guarded('regenerateCodes'));
    }

    use PasswordValidationRules;

    abstract protected function guard(): string;

    /** @return list<Slot> The slots whose package sections this page draws. */
    protected function slots(): array
    {
        return [Slot::Security];
    }

    public string $name = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $confirmable_password = '';

    /** The action waiting for the password to be confirmed. */
    #[Locked]
    public ?string $pendingAction = null;

    #[Locked]
    public ?string $pendingArgument = null;

    /** The waiting action takes only a passkey: a staff member who has one changing how they sign in. */
    #[Locked]
    public bool $passkeyOnly = false;

    /** The waiting action takes a fresh sign in through the company's only way in, which may be all this person has. */
    #[Locked]
    public bool $signInAgain = false;

    public bool $setupShown = false;

    public string $code = '';

    /** Shown once, right after enrolling or regenerating. */
    #[Locked]
    public array $freshCodes = [];

    public bool $saved = false;

    /** The Add a passkey dialog is open (after the step up). */
    public bool $addingPasskey = false;

    public function removePasskeyAction(): Action
    {
        return Action::make('removePasskey')->label('Remove')->color('danger')->link()
            ->requiresConfirmation()
            ->modalHeading('Remove this passkey')
            ->modalDescription('The passkey will stop working for this account at once. Remove it from your phone, computer or password manager as well if you no longer want it there.')
            ->modalSubmitActionLabel('Remove')
            ->action(fn (array $arguments) => $this->guarded('removePasskey', $arguments['passkey'] ?? null));
    }

    public function mount(): void
    {

        $this->name = (string) $this->account()->name;
    }

    protected function account(): Model
    {
        return Auth::guard($this->guard())->user();
    }

    public function saveName(): void
    {
        app(OwnAccount::class)->rename($this->account(), $this->name);
        session()->flash('profile', 'Saved.');
    }

    public function changePassword(): void
    {
        abort_if($this->onlyWayIn() !== null, 403);
        $this->resetErrorBag();
        $account = $this->account();
        $generation = app(OwnAccount::class)->changePassword($account, $this->guard(), [
            'current_password' => $this->current_password, 'password' => $this->password, 'password_confirmation' => $this->password_confirmation,
        ]);
        session()->put(SignInGate::generationKey($this->guard()), $generation);
        StepUp::stamp($this->guard());

        $this->reset('current_password', 'password', 'password_confirmation');
        session()->flash('password', 'Password changed. Every other session was signed out.');
    }

    /** Runs a guarded action now, or after the password is confirmed. */
    public function guarded(string $action, ?string $argument = null): void
    {
        abort_unless(in_array($action, $this->guardedActions(), true), 400);
        abort_unless($this->allows($action), 403);
        abort_if(in_array($action, ['startSetup', 'startPasskey', 'startEmailChange'], true) && $this->onlyWayIn() !== null, 403);

        $passkeyOnly = $this->needsPasskey($action);
        $provider = in_array($action, ['signOutSession', 'signOutOthers', 'forgetDevice'], true) ? $this->onlyWayIn() : null;
        $confirmed = match (true) {
            $provider !== null => StepUp::confirmed($this->guard()) || StepUp::signedInRecentlyWith($provider->key()),
            $passkeyOnly => StepUp::confirmedByPasskey($this->guard()),
            default => StepUp::confirmed($this->guard()),
        };
        if ($confirmed) {
            $this->{$action}($argument);

            return;
        }

        $this->pendingAction = $action;
        $this->pendingArgument = $argument;
        $this->passkeyOnly = $passkeyOnly;
        $this->signInAgain = $provider !== null;
    }

    /**
     * Signs this browser out and starts a sign in through the company's only way in, the step up for a person who
     * signed in through it too long ago.
     */
    public function signInAgain(): void
    {
        $provider = $this->onlyWayIn();
        abort_if($provider === null, 403);

        Auth::guard($this->guard())->logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->redirectRoute($provider->signInRoute());
    }

    /**
     * A section a package drew on this page asks for the step up before one of its own changes (`security-step-up`).
     * Confirmed recently, it hears back at once (`security-stepped-up`, sent to that section only); otherwise after
     * this page's password or passkey prompt. The section checks StepUp itself before it changes anything, so this
     * only spares it a prompt of its own.
     *
     * @api
     */
    #[On('security-step-up')]
    public function stepUpForSection(string $section, string $action): void
    {
        $drawn = app(SlotRegistry::class)->sections($this->slots(), $this->account())->pluck('component');
        if (! $drawn->contains($section)) {
            return;
        }

        $argument = json_encode(['section' => $section, 'action' => $action], JSON_THROW_ON_ERROR);
        if (StepUp::confirmed($this->guard())) {
            $this->resumeSection($argument);

            return;
        }

        $this->pendingAction = 'resumeSection';
        $this->pendingArgument = $argument;
        $this->passkeyOnly = false;
    }

    /** Tells the section that asked that the step up is done. */
    protected function resumeSection(?string $argument): void
    {
        ['section' => $section, 'action' => $action] = json_decode((string) $argument, true, flags: JSON_THROW_ON_ERROR);
        $this->dispatch('security-stepped-up', action: $action)->to($section);
    }

    /** @return list<string> What guarded() may run. */
    protected function guardedActions(): array
    {
        return ['startSetup', 'regenerateCodes', 'disableTwoFactor', 'signOutSession', 'signOutOthers', 'startPasskey', 'removePasskey', 'forgetDevice'];
    }

    /**
     * Whether this account may run the guarded action at all.
     *
     * @api
     */
    protected function allows(string $action): bool
    {
        return true;
    }

    /**
     * Whether the guarded action takes a passkey, where the password is not enough.
     *
     * @api
     */
    protected function needsPasskey(string $action): bool
    {
        return false;
    }

    /**
     * Why this account cannot remove a passkey now, or null when it can.
     *
     * @api
     */
    protected function keepsPasskeys(): ?string
    {
        return null;
    }

    /**
     * The paragraphs that introduce the page.
     *
     * @return list<string>|null the paragraphs, or null for the usual ones
     *
     * @api
     */
    protected function introduction(): ?array
    {
        return null;
    }

    public function confirmPassword(): void
    {
        $this->resetErrorBag();
        if ($this->passkeyOnly) {
            throw ValidationException::withMessages(['confirmable_password' => 'Confirm with one of your passkeys to continue.']);
        }
        if ($this->signInAgain) {
            throw ValidationException::withMessages(['confirmable_password' => 'Sign in again to continue.']);
        }
        StepUp::confirmPassword($this->account(), $this->guard(), $this->confirmable_password);
        $this->confirmable_password = '';
        [$action, $argument] = [$this->pendingAction, $this->pendingArgument];
        $this->pendingAction = $this->pendingArgument = null;

        if ($action !== null) {
            $this->{$action}($argument);
        }
    }

    /** @return array<string, mixed> Step up by passkey: options for this account's own passkeys. */
    public function passkeyStepUpOptions(): array
    {
        return app(Passkeys::class)->assertionOptions($this->account(), $this->guard());
    }

    /** @param  array<string, mixed>  $credential */
    public function confirmWithPasskey(array $credential): void
    {
        $this->resetErrorBag();

        try {
            app(Passkeys::class)->verify($credential, $this->account(), $this->guard());
        } catch (PasskeyRejected $e) {
            throw ValidationException::withMessages(['confirmable_password' => $e->getMessage()]);
        }

        StepUp::stampPasskey($this->guard());
        [$action, $argument] = [$this->pendingAction, $this->pendingArgument];
        $this->pendingAction = $this->pendingArgument = null;
        $this->passkeyOnly = $this->signInAgain = false;

        if ($action !== null) {
            $this->{$action}($argument);
        }
    }

    protected function startPasskey(): void
    {
        $this->addingPasskey = true;
    }

    /** @return array<string, mixed> */
    public function passkeyRegistrationOptions(): array
    {
        StepUp::ensureFor($this->account(), $this->guard());
        abort_if($this->needsPasskey('startPasskey') && ! StepUp::confirmedByPasskey($this->guard()), 403);

        return app(Passkeys::class)->registrationOptions($this->account(), $this->guard());
    }

    /** @param  array<string, mixed>  $credential */
    public function registerPasskey(string $name, array $credential): void
    {
        StepUp::ensureFor($this->account(), $this->guard());
        abort_if($this->needsPasskey('startPasskey') && ! StepUp::confirmedByPasskey($this->guard()), 403);
        if (mb_strlen(trim($name)) > 100) {
            throw ValidationException::withMessages(['passkey' => 'Keep the name to 100 characters or fewer.']);
        }

        try {
            $passkey = app(Passkeys::class)->register($this->account(), $this->guard(), $name, $credential);
        } catch (PasskeyRejected $e) {
            throw ValidationException::withMessages(['passkey' => $e->getMessage()]);
        }

        $this->addingPasskey = false;
        Audit::record('security', 'passkey_added', $this->account(), ['name' => $passkey->name, 'rp_id' => $passkey->rp_id]);
        app(SecurityMail::class)->send($this->account(), new SecurityNotice('A passkey was added', "The passkey \"{$passkey->name}\" was added to your account and can be used to sign in."));
        session()->flash('passkey_status', 'Passkey added. You can sign in with it now.');
    }

    public function cancelPasskey(): void
    {
        $this->addingPasskey = false;
    }

    protected function removePasskey(?string $publicId): void
    {
        if ($kept = $this->keepsPasskeys()) {
            session()->flash('passkey_status', $kept);

            return;
        }

        try {
            $passkey = app(Passkeys::class)->delete($this->account(), $this->guard(), (string) $publicId);
        } catch (PasskeyRejected $e) {
            session()->flash('passkey_status', $e->getMessage());

            return;
        }

        Audit::record('security', 'passkey_removed', $this->account(), ['name' => $passkey->name, 'rp_id' => $passkey->rp_id, 'added' => $passkey->created_at?->toDateString(), 'last used' => $passkey->last_used_at?->toDateString() ?? 'never']);
        app(SecurityMail::class)->send($this->account(), new SecurityNotice('A passkey was removed', "The passkey \"{$passkey->name}\" was removed and can no longer be used to sign in."));
        session()->flash('passkey_status', 'Passkey removed.');
    }

    public function cancelConfirm(): void
    {
        $this->pendingAction = $this->pendingArgument = null;
        $this->passkeyOnly = $this->signInAgain = false;
        $this->confirmable_password = '';
    }

    protected function startSetup(): void
    {
        app(TwoFactorManager::class)->start($this->account(), $this->guard());
        $this->setupShown = true;
    }

    public function confirmSetup(): void
    {
        abort_unless($this->allows('startSetup'), 403);
        $this->resetErrorBag();
        $this->freshCodes = app(TwoFactorManager::class)->confirm($this->account(), $this->guard(), $this->code);
        $this->reset('code', 'setupShown');
    }

    public function cancelSetup(): void
    {
        app(TwoFactorManager::class)->cancel($this->account(), $this->guard());
        $this->reset('code', 'setupShown');
    }

    protected function regenerateCodes(): void
    {
        $this->freshCodes = app(TwoFactorManager::class)->regenerateRecoveryCodes($this->account(), $this->guard());
    }

    public function hideCodes(): void
    {
        $this->freshCodes = [];
    }

    protected function disableTwoFactor(): void
    {
        app(TwoFactorManager::class)->disable($this->account(), $this->guard());
        session()->flash('twoFactor', 'Two factor authentication is off. Every other session was signed out.');
    }

    /** This account's sessions on this side (admin and company sessions share the table). @return list<array> */
    protected function sessions(): array
    {
        $loginKey = Auth::guard($this->guard())->getName();
        $current = session()->getId();

        return DB::table('sessions')->where('user_id', $this->account()->getKey())->orderByDesc('last_activity')->get()
            ->filter(function ($row) use ($loginKey) {
                $data = @unserialize(base64_decode((string) $row->payload), ['allowed_classes' => false]);

                return is_array($data) && array_key_exists($loginKey, $data);
            })
            ->map(fn ($row) => [
                'handle' => OwnAccount::handle($row->id),
                'current' => hash_equals($row->id, $current),
                'device' => ($ua = UserAgent::parse((string) $row->user_agent))['browser'].' on '.$ua['os'],
                'ip' => $row->ip_address,
                'active' => Carbon::createFromTimestamp($row->last_activity),
            ])->values()->all();
    }

    protected function signOutSession(?string $handle): void
    {
        app(OwnAccount::class)->signOutSession($this->account(), (string) $handle, session()->getId());
        session()->flash('sessions', 'Session signed out.');
    }

    protected function signOutOthers(): void
    {
        $handles = collect($this->sessions())->reject(fn ($s) => $s['current'])->pluck('handle');
        app(OwnAccount::class)->signOutOthers($this->account(), $handles, session()->getId());
        session()->flash('sessions', 'Every other session was signed out.');
    }

    /**
     * Forgets one of this user's browsers: its next sign in is announced, and its failures count toward the
     * ceiling.
     */
    protected function forgetDevice(?string $publicId): void
    {
        abort_unless($this->account() instanceof User, 404);
        app(OwnAccount::class)->forgetDevice($this->account(), (string) $publicId);
        session()->flash('devices', 'Browser forgotten.');
    }

    /** The provider that is this company's only way in, or null when passwords, authenticator apps and passkeys sign in. */
    protected function onlyWayIn(): ?SignInProvider
    {
        return $this->account() instanceof User ? app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant()) : null;
    }

    /** @return array{label: string, linked: bool, elsewhere: bool, email: ?string, only: bool}|null while the company offers its OIDC provider */
    private function oidc(User $account): ?array
    {
        $provider = app(SignInProviders::class)->find(OidcProvider::KEY);
        if ($provider === null || ! $provider->offeredTo(app(Tenancy::class)->tenant())) {
            return null;
        }
        $linked = $account->identity_provider === OidcAccounts::PROVIDER && $account->external_id !== null;

        return ['label' => $provider->label(), 'linked' => $linked, 'elsewhere' => ! $linked && $account->external_id !== null, 'email' => $account->identity_email,
            'only' => $this->onlyWayIn() !== null];
    }

    public function render(): View
    {
        $account = $this->account();
        $manager = app(TwoFactorManager::class);
        $secret = $this->setupShown ? $manager->pendingSecret($account, $this->guard()) : null;
        $only = $this->onlyWayIn();

        return view('livewire.security.page', [
            'account' => $account,
            'twoFactorOn' => $account->hasEnabledTotp(),
            'setupPending' => ! $this->setupShown && $manager->pendingSecret($account, $this->guard()) !== null,
            'secret' => $secret,
            'qr' => $secret ? $manager->qrCodeSvg($account, $secret) : null,
            'recoveryLeft' => count(RecoveryCodes::decode($account->two_factor_recovery_codes)),
            'sessions' => $this->sessions(),
            'devices' => $account instanceof User ? KnownDevice::where('user_id', $account->getKey())->whereNull('revoked_at')->orderByDesc('last_seen_at')->get() : null,
            'thisDevice' => $account instanceof User ? KnownDevices::current($account)?->getKey() : null,
            'passkeys' => $account->passkeys()->latest('id')->get(),
            'passkeysHere' => app(Passkeys::class)->availableOn(request()->getHost()),
            'onlyWayIn' => $only,
            'authenticatorApp' => $only === null && $this->allows('startSetup'),
            'removingNeedsPasskey' => $this->needsPasskey('removePasskey'),
            'introduction' => $this->introduction(),
            'mailOff' => MailSwitch::off(),
            'sections' => app(SlotRegistry::class)->sections($this->slots(), $account),
            'oidc' => $account instanceof User ? $this->oidc($account) : null,
        ]);
    }
}
