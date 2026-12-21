<?php

namespace App\Livewire\Security;

use App\Auth\Oidc\OidcAccounts;
use App\Auth\OwnAccount;
use App\Filament\Action;
use App\Mail\MailSwitch;
use App\Slots\Slot;
use App\Writes\Conflict;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

#[Layout('layouts::tenant')]
#[Title('Security')]
class CompanySecurity extends SecurityPage
{
    protected function guard(): string
    {
        return 'web';
    }

    protected function slots(): array
    {
        return [...parent::slots(), Slot::CompanySecurity];
    }

    protected function guardedActions(): array
    {
        return [...parent::guardedActions(), 'startEmailChange', 'unlinkOidc'];
    }

    public function unlinkOidcAction(): Action
    {
        return Action::make('unlinkOidc')->label('Unlink')->color('danger')->link()
            ->requiresConfirmation()
            ->modalHeading('Unlink your sign in provider')
            ->modalDescription('Signing in with your provider will stop reaching this account. Your password and passkeys keep working. You can link again at any time.')
            ->modalSubmitActionLabel('Unlink')
            ->action(fn () => $this->guarded('unlinkOidc'));
    }

    protected function unlinkOidc(?string $argument = null): void
    {
        try {
            app(OidcAccounts::class)->unlink($this->account());
        } catch (Conflict $e) {
            session()->flash('oidc_status', $e->getMessage());

            return;
        }
        session()->flash('oidc_status', 'Unlinked.');
    }

    /** The address being changed to, as typed. */
    public string $newEmail = '';

    /** The code from the new address. */
    public string $emailCode = '';

    /**
     * Sends a code to the new address; the email changes only when it comes back. After the password or passkey
     * step up. With the install's mail off, the step up alone confirms it and the email changes at once.
     */
    protected function startEmailChange(?string $argument = null): void
    {
        $this->resetErrorBag('newEmail');
        if (MailSwitch::off()) {
            $new = app(OwnAccount::class)->changeEmailWithoutMail($this->account(), $this->newEmail);
            $this->newEmail = '';
            session()->flash('email_change', "Your email is now {$new}.");

            return;
        }
        $new = app(OwnAccount::class)->startEmailChange($this->account(), $this->newEmail);
        $this->newEmail = '';
        session()->flash('email_change', "We sent a code to {$new}.");
    }

    /** The code from the new address changes the email, and the old address is told. Five tries per code. */
    public function confirmEmailChange(): void
    {
        $this->resetErrorBag('emailCode');
        $new = app(OwnAccount::class)->confirmEmailChange($this->account(), $this->emailCode);
        $this->emailCode = '';
        session()->flash('email_change', "Your email is now {$new}.");
    }

    public function cancelEmailChange(): void
    {
        app(OwnAccount::class)->cancelEmailChange($this->account());
        $this->emailCode = '';
    }
}
