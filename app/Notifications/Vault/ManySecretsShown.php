<?php

namespace App\Notifications\Vault;

use App\Inbox\KeptInInbox;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To a company's Admins when one person shows an unusual number of secrets in an hour. */
class ManySecretsShown extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly Tenant $tenant, public readonly User $by, public readonly int $count) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->by->name.' has shown '.$this->count.' secrets in the last hour')
            ->greeting($this->greet($notifiable))
            ->line($this->by->name.' ('.$this->by->email.') has shown '.$this->count.' secrets from '.$this->tenant->name.'\'s vault in the last hour, more than usual.')
            ->line('If that was expected, there is nothing to do. If not, turn off their account on the Users page and change the secrets they saw: the Vault page lists them.')
            ->action('Open the Vault', $this->tenant->url('/vault'));
    }
}
