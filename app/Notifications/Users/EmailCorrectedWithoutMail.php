<?php

namespace App\Notifications\Users;

use App\Inbox\KeptInInbox;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person an Admin, or TekStacks support, changed their email while the install's mail is off: the mail gate
 * keeps it in their Inbox. It carries no link, since nothing secret is kept at rest.
 */
class EmailCorrectedWithoutMail extends Notification implements KeptInInbox
{
    use Greets;

    /**
     * @param  string  $by  who changed it, as the person reads it: "Pat Jones, an administrator," or "TekStacks support"
     */
    public function __construct(public readonly string $from, public readonly string $to, public readonly string $by) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your TekStacks email was changed')->greeting($this->greet($notifiable))
            ->line("{$this->by} changed your TekStacks email from {$this->from} to {$this->to}. You sign in with the new address.")
            ->line('If that is wrong, contact your administrator.');
    }
}
