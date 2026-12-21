<?php

namespace App\Notifications\Users;

use App\Inbox\KeptInInbox;
use App\Models\User;
use App\Notifications\Channels\InAppChannel;
use App\Notifications\Concerns\Greets;
use App\Tenancy\Tenancy;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification as Notifications;
use Throwable;

/**
 * A deactivated user was turned away: refused at a sign in provider's sign in, or a directory tried to provision their
 * address. Everyone in the company who can manage users hears of it by email and in the bell, with the remedy, at most
 * once a day per person, so a directory retrying every 40 minutes does not flood
 * anyone. $directory names who tried to provision, such as a provider's label.
 */
class DeactivatedUserTurnedAway extends Notification implements KeptInInbox
{
    use Greets;

    public const SIGN_IN = 'sign_in';

    public const PROVISIONING = 'provisioning';

    public function __construct(public readonly User $person, public readonly string $by, public readonly ?string $address = null, public readonly string $directory = 'Your directory') {}

    /**
     * Alerts the current company's users who can manage users that $person was turned away, unless they already heard
     * about $person today. A failed send is reported, never thrown: the refusal itself must still be answered.
     */
    public static function alert(User $person, string $by, ?string $address = null, string $directory = 'Your directory'): void
    {
        $tenant = app(Tenancy::class)->tenant();
        if (! Cache::add('turned-away:'.$tenant->getKey().':'.$person->getKey(), true, now()->addDay())) {
            return;
        }

        try {
            $recipients = User::query()->whereNull('deactivated_at')->get()->filter(fn (User $user) => $user->can('users.manage'));
            Notifications::send($recipients, new self($person, $by, $address, $directory));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', InAppChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tenant = $this->person->tenant;

        return (new MailMessage)
            ->subject("{$tenant->name}: {$this->title()}")
            ->greeting($this->greet($notifiable))
            ->line($this->body())
            ->action('Open Users', $tenant->route('users.index'));
    }

    /** @return array{kind: string, title: string, body: string} */
    public function toInApp(object $notifiable): array
    {
        return ['kind' => 'user_turned_away', 'title' => $this->title(), 'body' => $this->body()];
    }

    private function title(): string
    {
        return $this->by === self::PROVISIONING
            ? "{$this->directory} tried to provision {$this->person->name}'s address, but they are deactivated"
            : "{$this->person->name} tried to sign in but is deactivated";
    }

    private function body(): string
    {
        $name = $this->person->name;

        return $this->by === self::PROVISIONING
            ? "{$this->directory} tried to provision {$this->address}, which belongs to {$name}, who is deactivated. Reactivate them under Users if this is the same person, or release their email if not."
            : "{$name} tried to sign in but is deactivated. Reactivate them under Users if they are back.";
    }
}
