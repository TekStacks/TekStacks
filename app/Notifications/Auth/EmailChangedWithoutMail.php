<?php

namespace App\Notifications\Auth;

use App\Inbox\KeptInInbox;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Records an email change made with the install's mail off: the mail gate keeps it in the person's Inbox. It carries
 * no link, since nothing secret is kept at rest.
 */
class EmailChangedWithoutMail extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly string $from, public readonly string $to) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your TekStacks email was changed')->greeting($this->greet($notifiable))
            ->line("Your TekStacks email was changed from {$this->from} to {$this->to}, after your password was entered.")
            ->line('If this was not you, change your password and tell an administrator of your company.');
    }
}
