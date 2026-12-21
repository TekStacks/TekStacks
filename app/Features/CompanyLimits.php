<?php

namespace App\Features;

use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Whether a company may add equipment or people, its seats, and how much it may store. Asset saving, user invites and
 * reactivation, the users page, the storage quota and any package that adds people ask it. The core's default is the
 * community edition: nothing limited, no seats. tekstacks.com binds its plan limits.
 *
 * @api
 */
#[Bind(CommunityLimits::class)]
interface CompanyLimits
{
    public function canAddAsset(Tenant $tenant, int $adding = 1): bool;

    /** @throws ValidationException keyed $field, with a way forward, when no more equipment fits */
    public function assertCanAddAsset(Tenant $tenant, string $field = 'asset'): void;

    /** Equipment the company has, not counting disposed. */
    public function assetsInUse(Tenant $tenant): int;

    /** Active team members, invited ones included. */
    public function usersInUse(Tenant $tenant): int;

    /** Whether one more person may be invited or turned back on. */
    public function canAddUser(Tenant $tenant): bool;

    /** @throws ValidationException keyed $field, with a way forward, when nobody more fits */
    public function assertCanAddUser(Tenant $tenant, string $field = 'email'): void;

    /** The seats the company has bought, or null when it buys none. */
    public function seats(Tenant $tenant): ?int;

    /** Every seat bought is taken by an active team member. */
    public function seatsFull(Tenant $tenant): bool;

    /** Where an Admin adds seats for the company, or null when it buys none. */
    public function addSeatsUrl(Tenant $tenant): ?string;

    /**
     * While fewer seats wait for the renewal: the seats paid for now and when the lower count starts. Null when nothing
     * waits, or when the company buys no seats.
     *
     * @return array{seats: int, until: Carbon}|null
     */
    public function seatsDecreasing(Tenant $tenant): ?array;

    /** The company's storage on the platform in bytes. Null means unlimited. */
    public function storageBytes(Tenant $tenant): ?int;

    /** The largest single upload in kilobytes. Null means unlimited. */
    public function largestFileKb(Tenant $tenant): ?int;
}
