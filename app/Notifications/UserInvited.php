<?php

namespace App\Notifications;

use App\Auth\Actor;
use App\Auth\PlatformStaff;
use App\Auth\SignIn\SignInProviders;
use App\Models\User;
use App\Notifications\Concerns\Greets;
use App\Support\LinkToken;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvited extends Notification
{
    use Greets;

    public const VALID_DAYS = 7;

    /** A company user, or a TekStacks site admin acting for the company (named as TekStacks). */
    public function __construct(private readonly Actor $invitedBy) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $tenant = $notifiable->tenant;
        // How to sign in, when a sign in provider is the company's only way in.
        $line = app(SignInProviders::class)->onlyWayIn($tenant)?->inviteLine($tenant, $notifiable);

        return (new MailMessage)
            ->subject("{$this->inviterName()} invited you to {$tenant->name}")
            ->greeting($this->greet($notifiable))
            ->line("{$this->inviterName()} invited you to {$tenant->name} on TekStacks.")
            ->lineIf($line !== null, (string) $line)
            ->action('Accept invitation', $tenant->route('invitation.accept', ['token' => LinkToken::for(LinkToken::INVITATION, $notifiable, now()->addDays(self::VALID_DAYS))]))
            ->line('The link expires in '.self::VALID_DAYS.' days.');
    }

    private function inviterName(): string
    {
        return $this->invitedBy instanceof PlatformStaff ? 'TekStacks' : $this->invitedBy->name;
    }
}
