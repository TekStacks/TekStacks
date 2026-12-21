<?php

namespace App\Notifications\Auth;

use App\Auth\Passwords\ResetLink;
use App\Inbox\KeptInInbox;
use App\Mail\MailSwitch;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Too many wrong passwords from unknown browsers: password sign in waits for a reset. The Inbox copy, kept with mail
 * off, leaves out the reset link, which would be a secret at rest, and names the reset command instead.
 */
class PasswordSignInPaused extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly string $resetToken) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Password sign in paused after failed attempts')
            ->greeting($this->greet($notifiable))
            ->line('Someone entered the wrong password for your account several times from a browser we do not know. None of those attempts got in, and nothing in your account changed.')
            ->line('Signing in with a password is paused until you reset it.');
        $mail = MailSwitch::off() ? $mail->line(AccountSecured::resetWithoutMail()) : $mail->action('Reset password', ResetLink::url($notifiable, $this->resetToken));

        return $mail->line('Passkeys and browsers you have signed in from before still work.');
    }
}
