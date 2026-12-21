<?php

namespace App\Notifications\Auth;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the new address when an Admin or TekStacks support changes someone's email: the change waits for this link.
 * Nothing else is sent here until it is confirmed.
 */
class EmailChangeLink extends Notification
{
    public const VALID_DAYS = 3;

    public function __construct(public readonly string $url, public readonly string $company) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your new email for '.$this->company)
            ->greeting('Confirm your new email')
            ->line('An administrator asked to make this address your '.$this->company.' email on TekStacks. It changes only when you confirm it.')
            ->action('Confirm this email', $this->url)
            ->line('The link works for '.self::VALID_DAYS.' days. If you did not expect this, ignore this email and nothing changes.')
            ->markdown('notifications::email', ['preheader' => 'Your email changes only when you confirm it.']);
    }
}
