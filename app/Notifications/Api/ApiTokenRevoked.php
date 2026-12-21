<?php

namespace App\Notifications\Api;

use App\Inbox\KeptInInbox;
use App\Models\ApiToken;
use App\Models\User;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApiTokenRevoked extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly ApiToken $token, public readonly User $by) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tenant = $this->token->tenant()->first();

        return (new MailMessage)
            ->subject('An API token was revoked')
            ->greeting($this->greet($notifiable))
            ->line($this->by->name.' ('.$this->by->email.') revoked the API token "'.$this->token->name.'" for '.$tenant?->name.'. Anything still using it is refused from now on.')
            ->action('Open API tokens', $tenant?->url('/settings/api-tokens') ?? url('/'));
    }
}
