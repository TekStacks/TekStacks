<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\Auth\SignIn\SecurityMail;
use App\Models\User;
use App\Notifications\Security\SecurityNotice;
use App\Support\LinkToken;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;

/**
 * The link an Admin's or support's email change sends to the new address. The page
 * asks for a click rather than acting on the open, so a mail scanner following links confirms nothing.
 */
class ConfirmEmailChangeController
{
    public function show(string $token): View
    {
        $user = $this->pending($token);

        return view('auth.confirm-email-change', ['token' => $token, 'email' => $user?->pending_email]);
    }

    public function store(string $token, SecurityMail $mail): RedirectResponse
    {
        $user = $this->pending($token) ?? abort(403, 'This link is not valid or has expired.');
        $new = (string) $user->pending_email;
        if (User::where('email', $new)->whereKeyNot($user->getKey())->exists()) {
            $this->clear($user);
            abort(409, 'Someone with that email is already a user here.');
        }

        $old = $user->email;
        $user->forceFill(['email' => $new, 'email_verified_at' => now()])->save();
        $this->clear($user);
        Audit::record('user', 'email_confirmed', $user, ['email' => $old.' to '.$new]);
        $mail->sendTo($old, new SecurityNotice('Your email address was changed', "Your TekStacks email is now {$new}, confirmed from that address.", 'If that is wrong, contact your administrator.'));

        return redirect()->route('login')->with('status', 'Your email is now '.$new.'. Sign in with it.');
    }

    /** The user the link names, while they are active and the same change it was sent for is still waiting. */
    private function pending(string $token): ?User
    {
        $claim = LinkToken::read(LinkToken::CONFIRM_EMAIL, $token);
        $user = LinkToken::user(LinkToken::CONFIRM_EMAIL, $token);

        return $user && $user->isActive() && $claim['secret'] !== null && $user->pending_email_by !== null && $user->pending_email !== null
            && $user->pending_email_expires_at?->isFuture() && Hash::check($claim['secret'], (string) $user->pending_email_code) ? $user : null;
    }

    private function clear(User $user): void
    {
        $user->forceFill(['pending_email' => null, 'pending_email_code' => null, 'pending_email_expires_at' => null, 'pending_email_attempts' => 0, 'pending_email_by' => null])->save();
    }
}
