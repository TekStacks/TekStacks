<?php

namespace App\Notifications\Vault;

use App\Inbox\KeptInInbox;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VaultExported extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly Tenant $tenant, public readonly User $by) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('The Vault was exported')
            ->greeting($this->greet($notifiable))
            ->line($this->by->name.' ('.$this->by->email.') exported every secret in '.$this->tenant->name.'\'s vault, in an encrypted file.')
            ->line('If that was not expected, turn off their account on the Users page and change the secrets.')
            ->action('Open the Vault', $this->tenant->url('/vault'));
    }
}
