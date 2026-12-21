<?php

namespace App\Billing;

use Illuminate\Container\Attributes\Bind;

/**
 * The free trial's terms and the grace periods, as the core and the packages read them: the Tenant's
 * deletion date, the Clients wind-down, the marketing site's pricing and the platform admin's trial registry. The
 * core's default is the community edition: no trial, no paused company or lost feature ever deleted, and a
 * declined sign up remembered nowhere. The billing package binds its trials and reaper.
 *
 * @api
 */
#[Bind(NoTrials::class)]
interface TrialTerms
{
    /** Days a free trial lasts; 0 when there is none. */
    public function trialDays(): int;

    /** Days a paused company is kept before it is deleted, or null when it never is. */
    public function graceDays(): ?int;

    /** Days the records of a feature the plan lost are kept before they are deleted, or null when they never are. */
    public function featureGraceDays(): ?int;

    /** A sign up's device id as the trial registry keeps it, or null when none is kept. */
    public function deviceHash(?string $deviceId): ?string;

    /** Remembers a declined sign up's email and device (already hashed) so the same person starts no trial. */
    public function declined(?string $email, ?string $deviceHash): void;
}
