<?php

namespace App\Auth\SignIn;

use App\Auth\Devices\KnownDevices;
use App\Auth\Devices\PasswordSuspension;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Checks a password for one guard and owns every throttle decision for it. An unknown address
 * costs one hash check against a cached dummy, answers with the same message and fills the same buckets,
 * so neither the reply nor its timing says whether an account exists. A company user's known browser has
 * its own bucket; unknown browsers count toward the account ceiling, which pauses password sign in.
 */
class PasswordCredential
{
    public function __construct(private readonly LoginThrottle $throttle, private readonly PasswordSuspension $suspension) {}

    public function verify(string $guard, string $scope, ?string $email, ?string $password, ?string $ip): Authenticatable
    {
        $provider = Auth::guard($guard)->getProvider();
        $lookup = LoginThrottle::stripControl($email);
        $account = $lookup !== '' ? $provider->retrieveByCredentials(['email' => $lookup]) : null;
        $device = $account instanceof User ? KnownDevices::current($account) : null;
        $who = LoginThrottle::identity($account, $email);

        if (! $device && $this->throttle->ceilingReached($scope, $who)) {
            throw new PasswordRejected($this->throttle->ceilingMessage());
        }
        if ($device && $this->throttle->deviceTooManyAttempts($device->getKey())) {
            throw new PasswordRejected($this->throttle->deviceLockoutMessage($device->getKey()), throttled: true);
        }
        if (! $device && $this->throttle->tooManyAttempts($scope, $who, $ip)) {
            throw new PasswordRejected($this->throttle->lockoutMessage($scope, $who, $ip), throttled: true);
        }

        if ($account === null) {
            Hash::check((string) $password, $this->dummyHash());
        }

        $inactive = $account !== null && method_exists($account, 'canSignInWithPassword') && ! $account->canSignInWithPassword();

        if ($account === null || $inactive || ! $provider->validateCredentials($account, ['password' => (string) $password])) {
            event(new Failed($guard, $account, ['email' => $email]));
            if ($device) {
                $this->throttle->hitDevice($device->getKey());

                throw new PasswordRejected($this->throttle->deviceFailureMessage($device->getKey()));
            }
            $this->throttle->hit($scope, $who, $ip);
            $this->throttle->hitCeiling($scope, $who);
            if ($this->throttle->ceilingReached($scope, $who)) {
                if ($account instanceof User) {
                    $this->suspension->suspend($account, 'ceiling');
                }

                throw new PasswordRejected($this->throttle->ceilingMessage());
            }

            throw new PasswordRejected($this->throttle->failureMessage($scope, $who, $ip));
        }

        if ($account instanceof User && $account->refusesPasswordSignIn($device !== null)) {
            throw new PasswordRejected('Reset your password to sign in.');
        }

        $provider->rehashPasswordIfRequired($account, ['password' => (string) $password]);
        $device ? $this->throttle->clearDevice($device->getKey()) : $this->throttle->clear($scope, $who, $ip);

        return $account;
    }

    /** Made once with the app's current hashing settings, so its cost always matches a real check. */
    private function dummyHash(): string
    {
        return Cache::rememberForever('auth.dummy-hash.'.config('hashing.driver'), fn () => Hash::make(Str::random(40)));
    }
}
