<?php

namespace App\Auth\SignIn;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Support\Htmlable;

/**
 * A way to sign in run by someone else, such as a company's own OIDC provider, registered into SignInProviders from
 * a package's service provider. The core asks it whether a company offers it and whether it is
 * the company's only way in, and draws its button; the provider runs its own sign in and hands the person to the
 * company's host with a LoginTicket issued for SignInMethod::provider($key).
 *
 * As the only way in it closes password sign in, password resets, invitation passwords and passkey sign in. Signing in
 * with a provider needs no second step from TekStacks: the provider did its own.
 *
 * @api
 */
interface SignInProvider
{
    /**
     * Lowercase letters, digits and dashes, such as `oidc`. It is the sign in method stored in the activity log
     * and login tickets, so never change it once released.
     */
    public function key(): string;

    /** The name a person sees, such as `Okta`: "This company signs in with Okta." */
    public function label(): string;

    /** Whether this company offers it, so its button shows on the sign in page. */
    public function offeredTo(Tenant $tenant): bool;

    /** Whether it is this company's only way in. Only an offered provider can be. */
    public function onlyWayIn(Tenant $tenant): bool;

    /** The button that starts its sign in, for the company's sign in page. */
    public function button(): Htmlable;

    /** The named route its sign in starts at, where an invitation goes when it is the only way in. */
    public function signInRoute(): string;

    /** Shown under the sign in page's title when it is the only way in, such as `With your work account.` */
    public function subtitle(): string;

    /** The line an invitation email adds when it is the company's only way in, or null for none. */
    public function inviteLine(Tenant $tenant, User $invited): ?string;

    /** The named route of its Trouble signing in? page, shown when it is the only way in, or null for none. */
    public function recoveryRoute(): ?string;

    /**
     * Whether signing in with it is the "confirm it is you" check for the Vault and API tokens, for a person with no
     * password or passkey to confirm with.
     */
    public function countsAsStepUp(): bool;
}
