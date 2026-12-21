<?php

namespace App\Billing;

/** The community edition's TrialTerms: no trial, nothing deleted for lapsing, no trial registry. */
final class NoTrials implements TrialTerms
{
    public function trialDays(): int
    {
        return 0;
    }

    public function graceDays(): ?int
    {
        return null;
    }

    public function featureGraceDays(): ?int
    {
        return null;
    }

    public function deviceHash(?string $deviceId): ?string
    {
        return null;
    }

    public function declined(?string $email, ?string $deviceHash): void {}
}
