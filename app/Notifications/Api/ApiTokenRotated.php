<?php

namespace App\Notifications\Api;

use App\Inbox\KeptInInbox;
use App\Models\ApiToken;
use App\Models\User;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApiTokenRotated extends Notification implements KeptInInbox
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
            ->subject('An API token was rotated')
            ->greeting($this->greet($notifiable))
            ->line($this->by->name.' ('.$this->by->email.') gave the API token "'.$this->token->name.'" for '.$tenant?->name.' a new secret. '
                .($this->token->inOverlap()
                    ? 'The old secret keeps working until '.$this->token->previous_expires_at->setTimezone($tenant?->timezone ?: 'UTC')->format('M j, g:i A T').', then it is refused.'
                    : 'The old secret stopped working at once.'))
            ->action('Open API tokens', $tenant?->url('/settings/api-tokens') ?? url('/'));
    }
}
