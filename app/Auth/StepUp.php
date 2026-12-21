<?php

namespace App\Auth;

use App\Auth\SignIn\SignInGate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * "Confirm it is you" before a credential change: the password or a
 * passkey, confirmed within config('auth.password_timeout') seconds,
 * per guard. A passkey confirmation that high-impact actions need lasts
 * PASSKEY_TIMEOUT seconds. Five wrong tries a minute per account on its
 * own limiter.
 */
final class StepUp
{
    public const MAX_ATTEMPTS = 5;

    /** Seconds a passkey confirmation lasts (15 minutes). */
    public const PASSKEY_TIMEOUT = 900;

    /** Seconds a sign in through a provider stands in for the password, for a person who may have none (15 minutes). */
    public const PROVIDER_SIGN_IN_TIMEOUT = 900;

    public static function key(string $guard): string
    {
        return "auth.password_confirmed_at.{$guard}";
    }

    public static function confirmed(string $guard): bool
    {
        return self::confirmedWithin($guard, (int) config('auth.password_timeout', 900));
    }

    /** Confirmed with the password or a passkey within the last $seconds. */
    public static function confirmedWithin(string $guard, int $seconds): bool
    {
        $at = (int) session(self::key($guard), 0);

        return $at > 0 && now()->getTimestamp() - $at < $seconds;
    }

    public static function stamp(string $guard): void
    {
        session()->put(self::key($guard), now()->getTimestamp());
    }

    /**
     * Confirmed with a passkey, not only the password, recently: what a staff member's new passkey and the high-impact
     * staff actions need, since a phished password and code cannot produce it.
     */
    public static function stampPasskey(string $guard): void
    {
        self::stamp($guard);
        session()->put("auth.passkey_confirmed_at.{$guard}", now()->getTimestamp());
    }

    public static function confirmedByPasskey(string $guard): bool
    {
        $at = (int) session("auth.passkey_confirmed_at.{$guard}", 0);

        return $at > 0 && now()->getTimestamp() - $at < self::PASSKEY_TIMEOUT;
    }

    /** This session signed in through the provider under $key within PROVIDER_SIGN_IN_TIMEOUT seconds. */
    public static function signedInRecentlyWith(string $key): bool
    {
        $at = (int) session(SignInGate::SIGNED_IN_AT_SESSION_KEY, 0);

        return session(SignInGate::METHOD_SESSION_KEY) === $key && $at > 0 && now()->getTimestamp() - $at < self::PROVIDER_SIGN_IN_TIMEOUT;
    }

    /** Refuses unless the signed in account is $account and has confirmed recently. */
    public static function ensureFor(Authenticatable $account, string $guard): void
    {
        if (Auth::guard($guard)->id() !== $account->getAuthIdentifier()) {
            throw ValidationException::withMessages(['confirmable_password' => 'This action is only available to the account owner.']);
        }

        if (! self::confirmed($guard)) {
            throw ValidationException::withMessages(['confirmable_password' => 'Please confirm your password to continue.']);
        }
    }

    public static function confirmPassword(Authenticatable $account, string $guard, string $password): void
    {
        $limiter = "step-up|{$guard}|{$account->getAuthIdentifier()}";

        if (RateLimiter::tooManyAttempts($limiter, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['confirmable_password' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($limiter), 'minutes' => 1])]);
        }

        if (! Auth::guard($guard)->getProvider()->validateCredentials($account, ['password' => $password])) {
            RateLimiter::hit($limiter, 60);

            throw ValidationException::withMessages(['confirmable_password' => 'This password does not match our records.']);
        }

        RateLimiter::clear($limiter);
        self::stamp($guard);
    }
}
