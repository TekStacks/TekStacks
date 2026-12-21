<?php

namespace App\Livewire\Concerns;

use App\Auth\PasskeyRejected;
use App\Auth\Passkeys;
use App\Auth\StepUp;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * High-impact actions that ask for a passkey at the moment of use, on the guard the component names: a phished
 * password and code can open a session but cannot take a high-impact action. The page shows a Confirm with your passkey
 * button (the passkeyStepUp script); a confirmation lasts 15 minutes.
 */
trait ConfirmsWithPasskey
{
    /** The guard whose signed in account confirms, such as the platform admin's `admin`. */
    abstract protected function passkeyGuard(): string;

    /** @return array<string, mixed> */
    public function passkeyStepUpOptions(): array
    {
        return app(Passkeys::class)->assertionOptions(auth($this->passkeyGuard())->user(), $this->passkeyGuard());
    }

    /** @param  array<string, mixed>  $credential */
    public function confirmWithPasskey(array $credential): void
    {
        try {
            app(Passkeys::class)->verify($credential, auth($this->passkeyGuard())->user(), $this->passkeyGuard());
        } catch (PasskeyRejected $e) {
            throw ValidationException::withMessages(['passkey' => $e->getMessage()]);
        }
        StepUp::stampPasskey($this->passkeyGuard());
        Notification::make()->title('Confirmed. High-impact actions are open for 15 minutes.')->success()->send();
    }

    public function passkeyConfirmed(): bool
    {
        return StepUp::confirmedByPasskey($this->passkeyGuard());
    }

    /** True when confirmed; otherwise says what to do and returns false. */
    protected function requirePasskey(): bool
    {
        if (StepUp::confirmedByPasskey($this->passkeyGuard())) {
            return true;
        }
        Notification::make()->title('Confirm with your passkey first')->body('Use Confirm with your passkey at the top of the page, then try again.')->warning()->send();

        return false;
    }
}
