<?php

namespace App\Notifications\Auth;

use App\Inbox\KeptInInbox;
use App\Models\SignInAlert;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A sign in from a browser not seen before, with the one time link that secures the account. */
class NewSignInNotice extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly SignInAlert $alert, public readonly string $url, public readonly string $method) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tz = $notifiable->tenant->timezone ?: 'UTC';

        return (new MailMessage)
            ->subject('New sign in from an unknown browser')
            ->greeting($this->greet($notifiable))
            ->line('Someone signed in to your account from a browser we have not seen before.')
            ->line('When: '.$this->alert->signed_in_at->setTimezone($tz)->format('M j, Y g:i a T'))
            ->line('Browser: '.($this->alert->browser ?? 'Unknown'))
            ->line('IP address: '.($this->alert->ip ?? 'Unknown'))
            ->line('Signed in with: '.$this->method)
            ->line('If this was you, there is nothing to do. If not:')
            ->action('Secure your account', $this->url)
            ->line('This signs out every session, including yours, forgets every browser, and requires a password reset before anyone can sign in with a password. The link works once and expires in 7 days.');
    }
}
