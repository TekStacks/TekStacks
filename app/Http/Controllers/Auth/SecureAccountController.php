<?php

namespace App\Http\Controllers\Auth;

use App\Audit\Audit;
use App\Auth\Devices\PasswordSuspension;
use App\Auth\SignIn\SecurityMail;
use App\Models\KnownDevice;
use App\Models\SignInAlert;
use App\Models\User;
use App\Notifications\Auth\AccountSecured;
use App\Support\LinkToken;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * The kill switch in the new sign in notice. Opening the link only shows a page, because mail
 * scanners open links; posting it secures the account. The link is one LinkToken whose secret names the alert, works
 * once and expires in seven days.
 */
class SecureAccountController
{
    /**
     * The alert the link names. The link's own expiry and address are not checked: the alert's expiry rules, and the
     * link must keep working after an intruder changed the address.
     */
    private function alert(string $token): ?SignInAlert
    {
        $claim = LinkToken::read(LinkToken::SECURE_ACCOUNT, $token, evenExpired: true);
        $alert = is_string($claim['secret'] ?? null) ? SignInAlert::where('token_hash', hash('sha256', $claim['secret']))->with('user')->first() : null;

        return $alert && $alert->user && $alert->user->public_id === $claim['public_id']
            && (int) $alert->user->tenant_id === (int) app(Tenancy::class)->tenant()->getKey() ? $alert : null;
    }

    private function state(?SignInAlert $alert): string
    {
        return match (true) {
            $alert === null => 'invalid',
            $alert->used_at !== null => 'used',
            $alert->expires_at->isPast() => 'expired',
            default => 'ready',
        };
    }

    public function show(string $token): Response
    {
        $alert = $this->alert($token);
        $state = $this->state($alert);

        return response()->view('auth.secure-account', ['state' => $state, 'alert' => $alert], match ($state) {
            'invalid' => 403, 'used', 'expired' => 410, default => 200
        });
    }

    public function store(Request $request, string $token, PasswordSuspension $suspension, SecurityMail $mail): Response
    {
        $alert = $this->alert($token);
        if ($this->state($alert) !== 'ready') {
            return $this->show($token);
        }

        $secured = DB::transaction(function () use ($alert, $suspension) {
            $locked = SignInAlert::whereKey($alert->getKey())->lockForUpdate()->first();
            if ($locked->used_at !== null) {
                return null;
            }
            $locked->forceFill(['used_at' => now()])->save();
            /** @var User $user */
            $user = User::withoutGlobalScope(TenantScope::class)->whereKey($locked->user_id)->lockForUpdate()->first();
            $cutoff = $locked->signed_in_at;

            // An authenticator app or passkeys added since that sign in may be the intruder's.
            if ($user->two_factor_confirmed_at !== null && $user->two_factor_confirmed_at->gte($cutoff)) {
                $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
            }
            $passkeys = $user->passkeys()->where('created_at', '>=', $cutoff)->get();
            $passkeys->each->delete();

            // An email changed since then may be the intruder's: put back the address this link was sent to, so the
            // reset goes to the owner. Any change still waiting goes too.
            $sentTo = $locked->email ? Str::lower($locked->email) : null;
            $restored = $sentTo !== null && Str::lower($user->email) !== $sentTo
                && ! User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $user->tenant_id)->where('email', $sentTo)->whereKeyNot($user->getKey())->exists();
            if ($restored) {
                Audit::record('security', 'email_restored', $user, ['email' => $user->email.' to '.$sentTo]);
                $user->forceFill(['email' => $sentTo]);
            }
            $user->forceFill(['pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null, 'pending_email_attempts' => 0, 'pending_email_by' => null]);

            $user->forceFill(['session_generation' => (int) $user->session_generation + 1, 'remember_token' => Str::random(60)])->save();
            $devices = KnownDevice::where('user_id', $user->getKey())->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $suspension->suspend($user, 'owner');
            Audit::record('security', 'account_secured_by_owner', $user, ['devices_forgotten' => $devices, 'passkeys_removed' => $passkeys->count()]);

            return $user;
        });

        if ($secured) {
            $mail->send($secured, new AccountSecured(Password::broker()->createToken($secured)));
            if (Auth::guard('web')->id() === $secured->getKey()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return response()->view('auth.secure-account', ['state' => $secured ? 'secured' : 'used', 'alert' => $alert], $secured ? 200 : 410);
    }
}
