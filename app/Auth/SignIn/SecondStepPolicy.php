<?php

namespace App\Auth\SignIn;

use App\Auth\PlatformStaff;
use App\Demo\Demo;
use App\Mail\MailSwitch;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;

/**
 * What else a sign in needs after its first factor:
 * a password asks for TOTP when enrolled, otherwise an emailed code; a passkey
 * or a brand new account asks for nothing more. With the install's mail off
 * nothing waits on an emailed code: a password alone completes the
 * sign in until the account adds an authenticator app or a passkey.
 */
class SecondStepPolicy
{
    public const USE_YOUR_PASSKEY = 'Sign in with your passkey. This install sends no email, so a password alone cannot finish signing you in.';

    public function for(Authenticatable $account, SignInMethod $method): SecondStep
    {
        $totp = method_exists($account, 'hasEnabledTotp') && $account->hasEnabledTotp();

        return match ($method) {
            // The demo's users have their logins listed on its landing page, and the demo sends no mail
            // (config/demo.php).
            SignInMethod::password() => match (true) {
                $account instanceof User && Demo::protects($account) => SecondStep::None,
                // Staff with a passkey finish with it and nothing else: a passkey cannot be relayed by a fake sign in page.
                $account instanceof PlatformStaff && $account instanceof PasskeyUser && $account->passkeys()->exists() => SecondStep::Passkey,
                $totp => SecondStep::Totp,
                MailSwitch::on() => SecondStep::EmailedCode,
                // A company user's passkey is the first factor on the sign in page, so a password cannot stand in for
                // it.
                $account instanceof PasskeyUser && $account->passkeys()->exists() => throw new SignInRefused(self::USE_YOUR_PASSKEY),
                default => SecondStep::None,
            },
            // A sign in provider did its own sign in, with the company's own MFA and policies; break
            // glass recovery is an Admin's passkey. The public demo's made up users are open to anyone by design
            // (config/demo.php).
            default => SecondStep::None,
        };
    }
}
