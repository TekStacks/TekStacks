<?php

namespace App\Auth;

use App\Actions\Fortify\PasswordValidationRules;
use App\Audit\Audit;
use App\Auth\SignIn\SecurityMail;
use App\Auth\SignIn\SignInProviders;
use App\Mail\MailSwitch;
use App\Models\KnownDevice;
use App\Models\SignInAlert;
use App\Models\User;
use App\Notifications\Auth\EmailChangeCode;
use App\Notifications\Auth\EmailChangedWithoutMail;
use App\Notifications\Security\SecurityNotice;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A person changing their own account from their Security page, a company user or
 * a platform admin: name, password, signed in sessions, known browsers, and for a company user their email. The account
 * is the actor, so no permission applies; the page asks for the password or a passkey first (step up) wherever it did
 * before, and that stays the page's job.
 */
final class OwnAccount
{
    use PasswordValidationRules;

    public function __construct(private readonly SecurityMail $mail) {}

    public function rename(Actor&Model $account, string $name): void
    {
        validator(['name' => $name], ['name' => ['required', 'string', 'max:255']])->validate();

        $account->forceFill(['name' => trim($name)])->save();
    }

    /**
     * A new password, after the current one. Every other session of the account is signed out by moving its session
     * generation on, which this returns for the caller's own session to keep.
     *
     * @param  array{current_password?: string, password?: string, password_confirmation?: string}  $input
     */
    public function changePassword(Actor&Model $account, string $guard, array $input): int
    {
        validator($input, ['current_password' => ['required', 'string'], 'password' => $this->passwordRules()])->validate();
        if (! Auth::guard($guard)->getProvider()->validateCredentials($account, ['password' => $input['current_password']])) {
            throw ValidationException::withMessages(['current_password' => 'This password does not match our records.']);
        }

        $account->forceFill([
            'password' => $input['password'],
            'session_generation' => (int) $account->newQuery()->whereKey($account->getKey())->value('session_generation') + 1,
            'remember_token' => Str::random(60),
        ])->save();

        Audit::record('security', 'password_changed', $account);
        $this->mail->send($account, new SecurityNotice('Your password was changed', 'Your password was changed and every other session was signed out.'));

        return (int) $account->session_generation;
    }

    /** Signs out one of the account's sessions, never $current, by its handle (an HMAC of the session id). */
    public function signOutSession(Actor&Model $account, string $handle, string $current): void
    {
        $row = DB::table('sessions')->where('user_id', $account->getKey())->where('id', '!=', $current)->get()
            ->first(fn ($row) => hash_equals(self::handle($row->id), $handle));

        if ($row === null) {
            throw ValidationException::withMessages(['sessions' => 'That session could not be found. It may already be signed out.']);
        }

        DB::table('sessions')->where('id', $row->id)->delete();
        Audit::record('security', 'session_revoked', $account, ['ip' => $row->ip_address]);
    }

    /** @param  iterable<string>  $handles  the account's other sessions, as the page lists them */
    public function signOutOthers(Actor&Model $account, iterable $handles, string $current): void
    {
        $count = 0;
        foreach ($handles as $handle) {
            $this->signOutSession($account, $handle, $current);
            $count++;
        }
        Audit::record('security', 'other_sessions_revoked', $account, ['count' => $count]);
    }

    /** How the page names a session without showing its id. */
    public static function handle(string $sessionId): string
    {
        return hash_hmac('sha256', $sessionId, (string) config('app.key'));
    }

    /**
     * Forgets one of the person's browsers: its next sign in is announced, and its failures count toward the ceiling.
     */
    public function forgetDevice(User $account, string $publicId): void
    {
        $device = KnownDevice::where('user_id', $account->getKey())->whereNull('revoked_at')->where('public_id', $publicId)->first()
            ?? throw ValidationException::withMessages(['devices' => 'That browser could not be found. It may already be forgotten.']);
        $device->forceFill(['revoked_at' => now()])->save();
        Audit::record('security', 'known_device_forgotten', $account, ['device' => $device->label]);
    }

    /**
     * Sends a code to the new address; the email changes only when it comes back. Returns the address as stored.
     */
    public function startEmailChange(User $user, string $email): string
    {
        $new = $this->newEmail($user, $email);
        $code = (string) random_int(100000, 999999);
        $user->forceFill(['pending_email' => $new, 'pending_email_code' => Hash::make($code), 'pending_email_expires_at' => now()->addMinutes(30), 'pending_email_attempts' => 0, 'pending_email_by' => null])->save();
        if (! $this->mail->sendTo($new, new EmailChangeCode($code, app(Tenancy::class)->tenant()->name))) {
            $user->forceFill(['pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null, 'pending_email_by' => null])->save();
            throw ValidationException::withMessages(['newEmail' => 'The code could not be sent to that address. Check it and try again.']);
        }

        return $new;
    }

    /**
     * With the install's mail off no code can prove the new address, so the password re-entered on the Security page
     * does: the email changes at once, audited, and an Inbox message records it.
     * Refused with mail on, and unless the person confirmed their password or a passkey recently. Returns the address
     * as stored.
     */
    public function changeEmailWithoutMail(User $user, string $email): string
    {
        if (MailSwitch::on()) {
            throw ValidationException::withMessages(['newEmail' => 'A code is sent to the new address to confirm it.']);
        }
        $this->refuseManagedEmail('newEmail');
        StepUp::ensureFor($user, 'web');
        $new = $this->newEmail($user, $email);

        $was = $user->email;
        $user->forceFill(['email' => $new, 'pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null, 'pending_email_attempts' => 0, 'pending_email_by' => null])->save();
        Audit::record('auth', 'email_changed', $user, ['from' => $was, 'to' => $new, 'confirmed_by' => StepUp::confirmedByPasskey('web') ? 'passkey' : 'password']);
        $this->mail->send($user->fresh(), new EmailChangedWithoutMail($was, $new));

        return $new;
    }

    /** The new address, lowercased, once it is valid, different and not someone else's here. */
    private function newEmail(User $user, string $email): string
    {
        $this->refuseManagedEmail('newEmail');
        $new = Str::lower(trim($email));
        validator(['newEmail' => $new], ['newEmail' => ['required', 'email:strict', 'max:255']])->validate();
        if ($new === Str::lower($user->email)) {
            throw ValidationException::withMessages(['newEmail' => 'That is already your email.']);
        }
        if (User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $user->tenant_id)->where('email', $new)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages(['newEmail' => 'Someone here already uses that email.']);
        }

        return $new;
    }

    /** The code from the new address changes the email, and the old address is told. Five tries per code. */
    public function confirmEmailChange(User $user, string $code): string
    {
        $this->refuseManagedEmail('emailCode');
        if ($user->pending_email === null || $user->pending_email_expires_at?->isPast() || $user->pending_email_attempts >= 5) {
            $user->forceFill(['pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null, 'pending_email_by' => null])->save();
            throw ValidationException::withMessages(['emailCode' => 'That code has expired. Start the change again.']);
        }
        if (! Hash::check(preg_replace('/\s+/', '', $code), (string) $user->pending_email_code)) {
            $user->increment('pending_email_attempts');
            throw ValidationException::withMessages(['emailCode' => 'That code is not right.']);
        }
        if (User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $user->tenant_id)->where('email', $user->pending_email)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages(['emailCode' => 'Someone here started using that email meanwhile. Choose another.']);
        }
        $was = $user->email;
        $new = $user->pending_email;
        $user->forceFill(['email' => $new, 'email_verified_at' => now(), 'pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null, 'pending_email_attempts' => 0, 'pending_email_by' => null])->save();
        Audit::record('auth', 'email_changed', $user, ['from' => $was, 'to' => $new]);
        $this->mail->sendTo($was, new SecurityNotice('Your TekStacks email was changed', "Your TekStacks email was changed to {$new}.", secureUrl: SignInAlert::linkForThisSession($user->fresh(), $was)));

        return $new;
    }

    /**
     * Refuses a change of email while the company's only way in is a sign in provider, which then owns the address.
     *
     * @throws ValidationException
     */
    private function refuseManagedEmail(string $field): void
    {
        if ($only = app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant())) {
            throw ValidationException::withMessages([$field => "Your email comes from {$only->label()}. Change it there."]);
        }
    }

    public function cancelEmailChange(User $user): void
    {
        $user->forceFill(['pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null, 'pending_email_attempts' => 0, 'pending_email_by' => null])->save();
    }
}
