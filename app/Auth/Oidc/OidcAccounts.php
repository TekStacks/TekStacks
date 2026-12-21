<?php

namespace App\Auth\Oidc;

use App\Audit\Audit;
use App\Auth\SignIn\SecurityMail;
use App\Auth\SignIn\SignInProviders;
use App\Features\CompanyLimits;
use App\Models\OidcSettings;
use App\Models\User;
use App\Notifications\Security\SecurityNotice;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OidcAccounts
{
    public const PROVIDER = 'oidc';

    public function __construct(private readonly OidcFlow $flow, private readonly SecurityMail $mail, private readonly OidcDebug $debug) {}

    /** @throws Conflict */
    public function unlink(User $user): void
    {
        $label = app(SignInProviders::class)->find(OidcProvider::KEY)?->label() ?? 'provider';
        if ($only = app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant())) {
            throw new Conflict("This company signs in with {$only->label()} only, so your {$label} account cannot be unlinked.");
        }
        if ($user->identity_provider !== self::PROVIDER || $user->external_id === null) {
            return;
        }

        $was = $user->identity_email;
        $user->forceFill($user->unlinkedIdentity())->save();
        Audit::record('auth', 'oidc_unlinked', $user, array_filter(['account' => $was]));
        $this->mail->send($user, new SecurityNotice("Your {$label} account was unlinked", "Your {$label} account".($was ? " ({$was})" : '').' was unlinked and can no longer be used to sign in.'));
    }

    /**
     * @return array{purpose: string, user: User}
     *
     * @throws OidcRefused
     */
    public function complete(?User $current): array
    {
        $subject = null;
        try {
            $result = $this->flow->finish();
            if ($result['purpose'] === OidcFlow::LINK) {
                $subject = $current;

                return ['purpose' => OidcFlow::LINK, 'user' => $this->link($current, $result['user'], $result['claims'])];
            }

            return ['purpose' => OidcFlow::SIGN_IN, 'user' => $this->match($result['claims'], $subject)];
        } catch (OidcRefused $e) {
            Audit::record('auth', 'oidc_refused', $subject, ['reason' => $e->reason]);

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $claims
     *
     * @throws OidcRefused
     */
    private function match(array $claims, ?User &$subject): User
    {
        $user = User::where('identity_provider', self::PROVIDER)->where('external_id', $claims['sub'])->where('identity_issuer', $claims['iss'])->first();
        if ($user) {
            $subject = $user;
            $this->debug->verdict('not checked: the subject is already linked to '.$user->email);
            $this->refuseTurnedOff($user);
            $this->follow($user, $claims);
            $this->proveEmail($user);

            return $user;
        }

        $email = is_string($claims['email'] ?? null) ? Str::lower(trim($claims['email'])) : '';
        [$verified, $verdict] = $email === '' ? [false, 'not confirmed: no email'] : $this->emailVerdict($claims, $email);
        $this->debug->verdict($verdict);
        if (! $verified) {
            throw new OidcRefused('Your provider did not confirm your email address, so TekStacks cannot find your account. Ask your administrator.', 'email_unverified');
        }
        $company = app(Tenancy::class)->tenant()->name;
        $candidate = User::where('email', $email)->first();
        if (! $candidate) {
            $created = $this->create($claims, $email);
            $subject = $created;

            return $created;
        }
        $subject = $candidate;
        if ($candidate->external_id !== null) {
            throw new OidcRefused("Your {$company} account is linked to another sign in. Sign in the usual way.", 'linked_elsewhere');
        }
        $this->refuseTurnedOff($candidate);
        if ($this->subjectTaken($claims)) {
            throw new OidcRefused('That account at your provider is already linked to someone else here. Ask your administrator.', 'subject_taken');
        }

        $this->write($candidate, $claims);

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $claims
     *
     * @throws OidcRefused
     */
    private function create(array $claims, string $email): User
    {
        $tenant = app(Tenancy::class)->tenant();
        $settings = OidcSettings::current();
        $role = $settings?->defaultRole;
        if (! $settings || ! $role || $role->isAdmin() || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $settings->allowsEmail($email)) {
            throw new OidcRefused("There is no {$tenant->name} account for {$email}. Ask your administrator to invite you.", 'no_account');
        }
        if ($this->subjectTaken($claims)) {
            throw new OidcRefused('That account at your provider is already linked to someone else here. Ask your administrator.', 'subject_taken');
        }
        if (! app(CompanyLimits::class)->canAddUser($tenant)) {
            throw new OidcRefused("{$tenant->name} has no room for another user. Ask your administrator.", 'user_limit');
        }

        $name = is_string($claims['name'] ?? null) ? trim($claims['name']) : '';

        return DB::transaction(function () use ($claims, $email, $name, $role) {
            $user = User::create(['name' => Str::limit($name !== '' ? $name : Str::before($email, '@'), 255, ''), 'email' => $email]);
            $user->forceFill(['identity_provider' => self::PROVIDER, 'external_id' => $claims['sub'], 'identity_issuer' => $claims['iss'], 'identity_email' => $email, 'email_verified_at' => now()])->save();
            $user->assignRole($role);
            Audit::record('auth', 'oidc_user_created', $user, ['role' => $role->name]);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $claims
     *
     * @throws OidcRefused
     */
    private function link(?User $current, mixed $startedBy, array $claims): User
    {
        $this->debug->verdict('not checked: linking a signed in account');
        if (! $current || $startedBy === null || (int) $startedBy !== (int) $current->getKey()) {
            throw new OidcRefused('That link was not started from this account. Start again from your Security page.', 'link_other_user');
        }
        $this->refuseTurnedOff($current);
        if ($current->external_id !== null) {
            throw new OidcRefused('Your account is already linked to a sign in provider.', 'link_already_linked');
        }
        if ($this->subjectTaken($claims)) {
            throw new OidcRefused('That account at your provider is already linked to someone else here.', 'link_taken');
        }

        $this->write($current, $claims);

        return $current;
    }

    /**
     * Any issuer counts: the unique index on the subject does not include it, so a company that changed its issuer
     * still holds the old links.
     *
     * @param  array<string, mixed>  $claims
     */
    private function subjectTaken(array $claims): bool
    {
        return User::where('identity_provider', self::PROVIDER)->where('external_id', $claims['sub'])->exists();
    }

    /** @param  array<string, mixed>  $claims */
    private function write(User $user, array $claims): void
    {
        $email = is_string($claims['email'] ?? null) ? Str::lower(trim($claims['email'])) : null;
        $user->forceFill(['identity_provider' => self::PROVIDER, 'external_id' => $claims['sub'], 'identity_issuer' => $claims['iss'], 'identity_email' => $email])->save();
        Audit::record('auth', 'oidc_linked', $user);
        $this->proveEmail($user);
    }

    /**
     * On a company whose only way in is this provider, the provider is the source of truth for who someone is: the name
     * follows the token, and so does the email when it counts as verified. An email someone else here already has is
     * refused and logged, and the old one stays. Audited by the model, with the provider as the actor.
     *
     * @param  array<string, mixed>  $claims
     */
    private function follow(User $user, array $claims): void
    {
        $only = app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant());
        if ($only === null || $only->key() !== OidcProvider::KEY) {
            return;
        }

        $name = is_string($claims['name'] ?? null) ? trim($claims['name']) : '';
        if ($name !== '') {
            $user->name = Str::limit($name, 255, '');
        }

        $email = is_string($claims['email'] ?? null) ? Str::lower(trim($claims['email'])) : '';
        if ($email !== '' && $email !== Str::lower($user->email) && filter_var($email, FILTER_VALIDATE_EMAIL) && $this->emailVerdict($claims, $email)[0]) {
            if (User::where('email', $email)->whereKeyNot($user->getKey())->exists()) {
                Audit::record('auth', 'oidc_email_refused', $user, ['email' => $email, 'reason' => 'taken']);
                $this->debug->verdict("not checked: the subject is already linked to {$user->email}; email not updated: {$email} is already used by someone else here");
            } else {
                $user->forceFill(['email' => $email, 'identity_email' => $email, 'email_verified_at' => now()]);
            }
        }

        if ($user->isDirty()) {
            Audit::as('sync', fn () => $user->save(), $only->label());
        }
    }

    /** Marks the user's email proven: a sign in through the provider proves the address on the account. */
    private function proveEmail(User $user): void
    {
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
    }

    /**
     * Whether the email counts as verified, and why. Any verified claim present that is not exactly true refuses. From
     * an Entra issuer, the email also counts as verified when it is one of the addresses in verified_primary_email.
     *
     * @param  array<string, mixed>  $claims
     * @param  string  $email  the token's email, trimmed and lowercased
     * @return array{0: bool, 1: string}
     */
    private function emailVerdict(array $claims, string $email): array
    {
        $issuer = (string) $claims['iss'];
        $names = app(VerifiedEmailClaims::class)->for($issuer);
        $present = array_intersect_key($claims, array_flip($names));
        $untrue = array_keys(array_filter($present, fn (mixed $value) => $value !== true));
        if ($untrue !== []) {
            return [false, 'not confirmed: '.implode(' and ', $untrue).' is not true'];
        }
        if ($present !== []) {
            return [true, 'confirmed by '.implode(' and ', array_keys($present))];
        }

        $entra = str_starts_with($issuer, VerifiedEmailClaims::ENTRA_ISSUER);
        if ($entra && $this->entraVerifiedPrimaryEmail($claims, $email)) {
            return [true, 'confirmed by verified_primary_email'];
        }

        return [false, 'not confirmed: no '.implode(', no ', $names).($entra ? ' and no matching verified_primary_email' : '')];
    }

    /**
     * Whether Entra's verified_primary_email claim, a list of addresses or a single one, holds the email.
     *
     * @param  array<string, mixed>  $claims
     */
    private function entraVerifiedPrimaryEmail(array $claims, string $email): bool
    {
        $verified = $claims['verified_primary_email'] ?? null;
        $verified = is_string($verified) ? [$verified] : $verified;
        if (! is_array($verified)) {
            return false;
        }

        foreach ($verified as $address) {
            if (is_string($address) && Str::lower(trim($address)) === $email) {
                return true;
            }
        }

        return false;
    }

    /** @throws OidcRefused */
    private function refuseTurnedOff(User $user): void
    {
        if (! $user->isActive()) {
            throw new OidcRefused('This account is turned off. Ask your administrator.', 'turned_off');
        }
    }
}
