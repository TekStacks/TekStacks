<?php

namespace App\Notifications\Auth;

use App\Auth\Passwords\ResetLink;
use App\Console\Commands\ResetUserPasswordCommand;
use App\Inbox\KeptInInbox;
use App\Install\DockerStack;
use App\Mail\MailSwitch;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Confirms the kill switch ran, with a fresh reset link. The Inbox copy, kept with mail off, leaves out the reset link,
 * which would be a secret at rest, and names the reset command instead.
 */
class AccountSecured extends Notification implements KeptInInbox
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
            ->subject('Your account is secured')
            ->greeting($this->greet($notifiable))
            ->line('Every session is signed out and every browser forgotten. Password sign in is paused until you reset your password.');
        if (MailSwitch::off()) {
            return $mail->line(self::resetWithoutMail())
                ->line('If you did not do this, reset your password anyway and tell your administrator.');
        }

        return $mail->action('Reset password', ResetLink::url($notifiable, $this->resetToken))
            ->line('If you did not do this, reset your password anyway and tell your administrator.');
    }

    public static function resetWithoutMail(): string
    {
        $where = ResetUserPasswordCommand::commandLine().(DockerStack::running() ? ', run from '.DockerStack::FOLDER : '');

        return "Reset your password with the server command {$where}, or ask whoever runs this install to reset it.";
    }
}
