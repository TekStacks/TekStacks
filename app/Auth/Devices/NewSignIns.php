<?php

namespace App\Auth\Devices;

use App\Audit\Audit;
use App\Auth\SignIn\SecurityMail;
use App\Auth\SignIn\SignInMethod;
use App\Models\KnownDevice;
use App\Models\SignInAlert;
use App\Models\User;
use App\Notifications\Auth\NewSignInNotice;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * Remembering the browser at sign in and announcing a new one. Runs just before the session
 * starts, so "signed in before" means before this one. A brand new account's first browser, and a sign
 * up, are never announced. Failures are reported and never stop the sign in.
 */
final class NewSignIns
{
    public function __construct(private readonly SecurityMail $mail) {}

    public function record(User $user, SignInMethod $method): void
    {
        try {
            $announce = ! in_array($method, [SignInMethod::signup(), SignInMethod::demo()], true) && KnownDevices::current($user) === null && $this->hasSignedInBefore($user);
            [$device, $created] = KnownDevices::remember($user);
            if ($announce && $created) {
                $this->announce($user, $device, $method);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function hasSignedInBefore(User $user): bool
    {
        return KnownDevice::where('user_id', $user->getKey())->exists()
            || Activity::where('log_name', 'auth')->where('event', 'login')->where('subject_type', $user->getMorphClass())->where('subject_id', $user->getKey())
                ->exists();
    }

    private function announce(User $user, KnownDevice $device, SignInMethod $method): void
    {
        $secret = Str::random(48);
        $alert = SignInAlert::create([
            'user_id' => $user->getKey(), 'known_device_id' => $device->getKey(), 'email' => $user->email,
            'token_hash' => hash('sha256', $secret), 'ip' => request()->ip(), 'browser' => $device->label,
            'signed_in_at' => now(), 'expires_at' => now()->addDays(7),
        ]);
        Audit::record('security', 'new_device_sign_in', $user, ['device' => $device->label, 'method' => $method->value]);
        $this->mail->send($user, new NewSignInNotice($alert, $alert->link($user, $secret), $method->label()));
    }
}
