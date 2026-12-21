<?php

namespace App\Auth\SignIn;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Normalizer;

/**
 * Password throttling. Buckets are scoped by guard and company, because the same email can
 * belong to several companies and to an admin. A known device has its own bucket; unknown devices fill
 * the account and IP buckets and the account ceiling, which pauses password sign in until a reset.
 *
 * Buckets are keyed by an identity from identity(): the matched account's id, so every spelling the
 * database matches to one account shares its buckets, or the normalized text when nothing matched.
 */
class LoginThrottle
{
    public const EMAIL_IP_ATTEMPTS = 5;

    public const EMAIL_IP_DECAY = 60;

    public const IP_ATTEMPTS = 30;

    public const IP_DECAY = 3600;

    public const DEVICE_ATTEMPTS = 5;

    public const DEVICE_DECAY = 60;

    public const CEILING_ATTEMPTS = 20;

    public const CEILING_DECAY = 86400;

    public function deviceTooManyAttempts(int $deviceId): bool
    {
        return RateLimiter::tooManyAttempts("login-device|{$deviceId}", self::DEVICE_ATTEMPTS);
    }

    public function hitDevice(int $deviceId): void
    {
        RateLimiter::hit("login-device|{$deviceId}", self::DEVICE_DECAY);
    }

    public function clearDevice(int $deviceId): void
    {
        RateLimiter::clear("login-device|{$deviceId}");
    }

    public function deviceLockoutMessage(int $deviceId): string
    {
        return __('auth.throttle', ['seconds' => $s = RateLimiter::availableIn("login-device|{$deviceId}"), 'minutes' => (int) ceil($s / 60)]);
    }

    public function deviceFailureMessage(int $deviceId): string
    {
        $remaining = RateLimiter::remaining("login-device|{$deviceId}", self::DEVICE_ATTEMPTS);

        return match (true) {
            $remaining <= 0 => __('auth.failed').' Sign in from this browser is paused. Please try again later.',
            $remaining <= 2 => __('auth.failed').' '.$remaining.' '.Str::plural('attempt', $remaining).' left before sign in from this browser is paused for a minute.',
            default => __('auth.failed'),
        };
    }

    public function hitCeiling(string $scope, string $identity): void
    {
        RateLimiter::hit($this->ceilingKey($scope, $identity), self::CEILING_DECAY);
    }

    public function ceilingReached(string $scope, string $identity): bool
    {
        return RateLimiter::tooManyAttempts($this->ceilingKey($scope, $identity), self::CEILING_ATTEMPTS);
    }

    public function ceilingMessage(): string
    {
        return __('auth.failed').' Reset your password to sign in.';
    }

    private function ceilingKey(string $scope, string $identity): string
    {
        return "login-ceiling|{$scope}|{$identity}";
    }

    /** The bucket identity for a sign in: the account it matched, else the address as typed, normalized. */
    public static function identity(?Authenticatable $account, ?string $email): string
    {
        return $account !== null ? 'id:'.$account->getAuthIdentifier() : 'email:'.self::normalizeEmail($email);
    }

    /**
     * Folds the spellings the database matches as one address: decomposes, drops combining marks and control and
     * invisible format characters, lowercases and transliterates.
     */
    public static function normalizeEmail(?string $email): string
    {
        $decomposed = Normalizer::normalize(self::stripControl($email), Normalizer::FORM_KD) ?: '';

        return Str::transliterate(Str::lower((string) preg_replace('/\p{M}/u', '', $decomposed)));
    }

    /** The address trimmed and without control or invisible format characters, as it is looked up. */
    public static function stripControl(?string $email): string
    {
        return trim((string) preg_replace('/\p{C}/u', '', (string) $email));
    }

    public function tooManyAttempts(string $scope, string $identity, ?string $ip): bool
    {
        return RateLimiter::tooManyAttempts($this->accountKey($scope, $identity, $ip), self::EMAIL_IP_ATTEMPTS)
            || RateLimiter::tooManyAttempts($this->ipKey($ip), self::IP_ATTEMPTS);
    }

    public function hit(string $scope, string $identity, ?string $ip): void
    {
        RateLimiter::hit($this->accountKey($scope, $identity, $ip), self::EMAIL_IP_DECAY);
        RateLimiter::hit($this->ipKey($ip), self::IP_DECAY);
    }

    /** A correct password clears its account and IP bucket, never the IP spray bucket. */
    public function clear(string $scope, string $identity, ?string $ip): void
    {
        RateLimiter::clear($this->accountKey($scope, $identity, $ip));
    }

    /** Moves every IP for this account onto fresh buckets at once and clears its ceiling (a completed reset). */
    public function clearAccount(string $scope, Authenticatable $account): void
    {
        $identity = self::identity($account, null);
        $key = $this->generationKey($scope, $identity);
        Cache::add($key, 0, 86400);
        Cache::increment($key);
        RateLimiter::clear($this->ceilingKey($scope, $identity));
    }

    public function attemptsRemaining(string $scope, string $identity, ?string $ip): int
    {
        return min(
            RateLimiter::remaining($this->accountKey($scope, $identity, $ip), self::EMAIL_IP_ATTEMPTS),
            RateLimiter::remaining($this->ipKey($ip), self::IP_ATTEMPTS),
        );
    }

    public function availableIn(string $scope, string $identity, ?string $ip): int
    {
        return max(RateLimiter::availableIn($this->accountKey($scope, $identity, $ip)), RateLimiter::availableIn($this->ipKey($ip)));
    }

    public function lockoutMessage(string $scope, string $identity, ?string $ip): string
    {
        return __('auth.throttle', ['seconds' => $s = $this->availableIn($scope, $identity, $ip), 'minutes' => (int) ceil($s / 60)]);
    }

    public function failureMessage(string $scope, string $identity, ?string $ip): string
    {
        $remaining = $this->attemptsRemaining($scope, $identity, $ip);
        $ipBinding = RateLimiter::remaining($this->ipKey($ip), self::IP_ATTEMPTS) < RateLimiter::remaining($this->accountKey($scope, $identity, $ip), self::EMAIL_IP_ATTEMPTS);

        return match (true) {
            $remaining <= 0 => __('auth.failed').' Sign in from this browser is paused. Please try again later.',
            $remaining <= 2 => __('auth.failed').' '.$remaining.' '.Str::plural('attempt', $remaining).' left before sign in from this browser is paused for '.($ipBinding ? 'an hour.' : 'a minute.'),
            default => __('auth.failed'),
        };
    }

    private function accountKey(string $scope, string $identity, ?string $ip): string
    {
        return "login|{$scope}|{$identity}|{$ip}|".(int) Cache::get($this->generationKey($scope, $identity), 0);
    }

    private function ipKey(?string $ip): string
    {
        return "login-ip|{$ip}";
    }

    private function generationKey(string $scope, string $identity): string
    {
        return "login-generation|{$scope}|{$identity}";
    }
}
