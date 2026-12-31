<?php

namespace App\Notifications\Assets;

use App\Inbox\KeptInInbox;
use App\Models\Asset;
use App\Notifications\Concerns\Greets;
use App\Support\RecordLink;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * The email first asks the reader to confirm with the assigned person that the equipment is really missing before
 * contacting a stranger: a report can be a mistake or phishing.
 */
class FoundDeviceReported extends Notification implements KeptInInbox
{
    use Greets;

    /** @param  array{name: string, email?: ?string, phone?: ?string, where?: ?string, note?: ?string}  $finder */
    public function __construct(public readonly Asset $asset, public readonly array $finder, public readonly bool $markedLost, public readonly ?string $reward = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $asset = $this->asset->loadMissing(['currentCustody.employee', 'location', 'tenant', 'organization']);
        $holder = $asset->currentCustody?->employee?->name;
        $first = match (true) {
            $holder !== null => "First, check with {$holder}, who it is assigned to, that it is really missing.",
            $asset->location !== null => "First, check that it is really missing from {$asset->location->name}.",
            default => 'First, check that it is really missing.',
        };
        $client = $asset->tenant->managesClients() && $asset->organization && ! $asset->organization->isTheTenantItself() ? " ({$asset->organization->name})" : '';

        $mail = (new MailMessage)
            ->subject("{$asset->tenant->name}: someone reports finding {$asset->displayName()}")
            ->greeting($this->greet($notifiable))
            ->line("Someone scanned the label on {$asset->displayName()}{$client} and says they found it.".($this->markedLost ? ' It is marked lost.' : ''))
            ->line($first.' A report can be a mistake or a phishing attempt, and the device may still be on a desk. Only then contact the finder, from a company address.')
            ->when($this->reward !== null, fn (MailMessage $m) => $m->line('Your page offers a reward: "'.($this->reward).'" The amount is yours to decide once it is back with you.'))
            ->line(new HtmlString('**From the finder**'))
            ->line('Name: '.($this->finder['name']));

        foreach (['email' => 'Email', 'phone' => 'Phone', 'where' => 'Where they found it', 'note' => 'Note'] as $key => $label) {
            if (filled($this->finder[$key] ?? null)) {
                $mail->line("{$label}: ".((string) $this->finder[$key]));
            }
        }

        return $mail->action('Open the equipment', RecordLink::for($asset->tenant, $asset))
            ->line('TekStacks passed this on and did not check who sent it.');
    }
}
