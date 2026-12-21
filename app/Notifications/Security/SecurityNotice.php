<?php

namespace App\Notifications\Security;

use App\Inbox\KeptInInbox;
use App\Mail\MailFooter;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A short security email about a change to the account. Sent now; cannot be turned off. With mail off it is kept in the
 * Inbox; one sent to an address no account holds any more has no Inbox and is dropped.
 */
class SecurityNotice extends Notification implements KeptInInbox
{
    use Greets;

    /**
     * $closing replaces the "if this was not you" line, for changes an administrator made. $secureUrl adds the Secure
     * your account button, for a change someone signed in as the person could have made.
     */
    public function __construct(public readonly string $subject, public readonly string $body, public readonly ?string $closing = null, public readonly ?string $secureUrl = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->greeting($this->greet($notifiable))->line($this->body);
        if ($this->secureUrl !== null) {
            return $mail->line('If this was not you:')->action('Secure your account', $this->secureUrl)
                ->line('This puts your email back to this address, signs out every session and sends a password reset here. The link works once and expires in 7 days.');
        }

        return $mail->line($this->closing ?? app(MailFooter::class)->notYou());
    }
}
