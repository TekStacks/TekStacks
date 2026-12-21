<?php

namespace App\Auth\TwoFactor;

use App\Audit\Audit;
use App\Auth\SignIn\SecurityMail;
use App\Auth\SignIn\SignInGate;
use App\Auth\StepUp;
use App\Notifications\Security\SecurityNotice;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * Enrolling, confirming, regenerating and turning off TOTP for a company user
 * or a platform admin. Every change needs a recent step up, writes
 * an audit entry and emails the owner.
 */
class TwoFactorManager
{
    public function __construct(
        private readonly TwoFactorAuthenticationProvider $provider,
        private readonly SecurityMail $mail,
    ) {}

    private static function pendingKey(Authenticatable $account, string $guard): string
    {
        return "auth.two_factor_enrollment.{$guard}.{$account->getAuthIdentifier()}";
    }

    public function pendingSecret(Authenticatable $account, string $guard): ?string
    {
        $value = session(self::pendingKey($account, $guard));

        return $value ? decrypt($value) : null;
    }

    /** Step one: a new secret, kept in the session until a code from the app confirms it. */
    public function start(Authenticatable&Model $account, string $guard): string
    {
        StepUp::ensureFor($account, $guard);

        if ($account->hasEnabledTotp()) {
            throw ValidationException::withMessages(['code' => 'Two factor authentication is already on for this account.']);
        }

        $secret = $this->pendingSecret($account, $guard) ?? $this->provider->generateSecretKey();
        session()->put(self::pendingKey($account, $guard), encrypt($secret));

        return $secret;
    }

    public function cancel(Authenticatable $account, string $guard): void
    {
        session()->forget(self::pendingKey($account, $guard));
    }

    public function qrCodeSvg(Authenticatable $account, string $secret): string
    {
        $url = $this->provider->qrCodeUrl(config('app.name'), $account->email, $secret);
        $writer = new Writer(new ImageRenderer(
            new RendererStyle(192, 1),
            new SvgImageBackEnd,
        ));

        return $writer->writeString($url);
    }

    /** Step two: a correct code turns TOTP on and returns the recovery codes, shown once. @return list<string> */
    public function confirm(Authenticatable&Model $account, string $guard, string $code): array
    {
        $secret = $this->pendingSecret($account, $guard) ?? throw ValidationException::withMessages(['code' => 'The setup has expired. Please start again.']);
        $limiter = "two-factor-enroll|{$guard}|{$account->getKey()}";

        if (RateLimiter::tooManyAttempts($limiter, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Please try again in '.RateLimiter::availableIn($limiter).' seconds.']);
        }

        if (! $this->provider->verify($secret, preg_replace('/\s+/', '', $code))) {
            RateLimiter::hit($limiter, 60);

            throw ValidationException::withMessages(['code' => 'That code is not valid. Please try again.']);
        }

        $codes = RecoveryCodes::generate();
        $account->forceFill([
            'two_factor_secret' => encrypt($secret),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => RecoveryCodes::encode($codes),
        ])->save();

        $this->cancel($account, $guard);
        Audit::record('security', 'two_factor_enabled', $account);
        $this->mail->send($account, new SecurityNotice('Two factor authentication is on', 'An authenticator app was added to your account. Signing in with your password now asks for a code from it.'));

        return $codes;
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(Authenticatable&Model $account, string $guard): array
    {
        StepUp::ensureFor($account, $guard);

        if (! $account->hasEnabledTotp()) {
            throw ValidationException::withMessages(['code' => 'Two factor authentication is off.']);
        }

        $codes = RecoveryCodes::generate();
        $account->forceFill(['two_factor_recovery_codes' => RecoveryCodes::encode($codes)])->save();

        Audit::record('security', 'recovery_codes_generated', $account);
        $this->mail->send($account, new SecurityNotice('New recovery codes were created', 'New recovery codes were created for your account. The old ones no longer work.'));

        return $codes;
    }

    /** Turns TOTP off and signs out every other session. */
    public function disable(Authenticatable&Model $account, string $guard): void
    {
        StepUp::ensureFor($account, $guard);

        if (! $account->hasEnabledTotp()) {
            return;
        }

        $account->forceFill([
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
            'session_generation' => (int) $account->newQuery()->whereKey($account->getKey())->value('session_generation') + 1,
            'remember_token' => Str::random(60),
        ])->save();
        session()->put(SignInGate::generationKey($guard), (int) $account->session_generation);   // this session stays

        Audit::record('security', 'two_factor_disabled', $account);
        $this->mail->send($account, new SecurityNotice('Two factor authentication is off', 'The authenticator app was removed from your account and every other session was signed out.'));
    }

    /** At sign in: a recovery code works once, under a row lock. Emails how many are left. */
    public function consumeRecoveryCode(Authenticatable&Model $account, string $code): bool
    {
        $remaining = DB::transaction(function () use ($account, $code) {
            $locked = $account->newQuery()->whereKey($account->getKey())->lockForUpdate()->first();
            $hashes = RecoveryCodes::decode($locked->two_factor_recovery_codes);
            $index = RecoveryCodes::find($hashes, $code);

            if ($index === null) {
                return null;
            }

            unset($hashes[$index]);
            $locked->forceFill(['two_factor_recovery_codes' => json_encode(array_values($hashes))])->save();

            return count($hashes);
        });

        if ($remaining === null) {
            return false;
        }

        Audit::record('security', 'recovery_code_used', $account, ['remaining' => $remaining]);
        $this->mail->send($account, new SecurityNotice('A recovery code was used', 'A recovery code was used to sign in to your account. '.trans_choice('{0} None remain.|{1} 1 remains.|[2,*] :count remain.', $remaining)));

        return true;
    }

    public function verifyCode(Authenticatable $account, string $code): bool
    {
        return $this->provider->verify(decrypt($account->two_factor_secret), $code);
    }
}
