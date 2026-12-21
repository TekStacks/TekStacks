<?php

namespace App\Inbox;

use App\Events\InboxMessageKept;
use App\Mail\MailFooter;
use App\Mail\MailSwitch;
use App\Models\InboxMessage;
use App\Models\User;
use App\Support\BroadcastConfig;
use App\Tenancy\Tenancy;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Str;
use Throwable;

/**
 * The Inbox's one write class: keeping a mail that mail off stopped, and a person marking their own messages read and
 * deleting them. No permission or plan feature: a person only ever reads their own, as with the bell
 * (App\Notifications\Inbox). Another person's message is not found, so a guessed public id is a 404. The Audited trait
 * records every write.
 */
final class InboxMessages
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * Called by the mail gate (App\Listeners\HoldMailWhileMailIsOff) for a mail it stops: a notification that is
     * KeptInInbox becomes a message for each recipient who is a user of the current company. Anything else, or no
     * company set, is dropped. A message that cannot be saved is reported and swallowed, so the flow that sent it
     * carries on. With broadcasting live, each recipient's mail icon is told on their own channel.
     */
    public function keep(MessageSending $event): void
    {
        $kind = $event->data['__laravel_notification'] ?? null;
        if (! is_string($kind) || ! is_a($kind, KeptInInbox::class, true) || ! $this->tenancy->initialized()) {
            return;
        }
        [$body, $actions] = $this->rendered($event->data);

        foreach ($event->message->getTo() as $address) {
            try {
                $user = User::query()->where('email', $address->getAddress())->first();
                if ($user === null) {
                    continue;
                }
                (new InboxMessage)->forceFill([
                    'user_id' => $user->getKey(),
                    'kind' => Str::snake(class_basename($kind)),
                    'subject' => Str::limit((string) $event->message->getSubject(), 252, '...'),
                    'body' => $body,
                    'actions' => $actions,
                ])->save();
                if (BroadcastConfig::live()) {
                    // event() rather than broadcast(): its pending broadcast fires on destruct, outside this try.
                    event(new InboxMessageKept($user->public_id, $this->unreadCount($user)));
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** Marks one of $by's messages read, once. */
    public function markRead(User $by, InboxMessage $message): InboxMessage
    {
        $this->ensureOwn($by, $message);
        if ($message->read_at === null) {
            $message->forceFill(['read_at' => now()])->save();
        }

        return $message;
    }

    public function delete(User $by, InboxMessage $message): void
    {
        $this->ensureOwn($by, $message);
        $message->delete();
    }

    public function unreadCount(User $user): int
    {
        return InboxMessage::query()->where('user_id', $user->getKey())->whereNull('read_at')->count();
    }

    /** The mail icon and sidebar link show while mail is off, or while the person still has messages. */
    public function shownTo(User $user): bool
    {
        return MailSwitch::off() || InboxMessage::query()->where('user_id', $user->getKey())->exists();
    }

    private function ensureOwn(User $by, InboxMessage $message): void
    {
        if ((int) $message->user_id !== (int) $by->getKey() || (int) $message->tenant_id !== (int) $by->tenant_id) {
            throw (new ModelNotFoundException)->setModel(InboxMessage::class, [$message->public_id]);
        }
    }

    /**
     * The mail's text as the notification template lays it out (resources/views/vendor/notifications/email.blade.php):
     * greeting, intro lines, the button, outro lines and salutation, if any. The button is a link placed before the outro.
     *
     * @param  array<string, mixed>  $data  a MailMessage's view data
     * @return array{0: list<string>, 1: list<array{label: string, url: string, at: int}>}
     */
    private function rendered(array $data): array
    {
        $text = fn (mixed $line) => trim($line instanceof Htmlable ? strip_tags($line->toHtml()) : (string) $line);
        $intro = array_map($text, $data['introLines'] ?? []);
        $body = [$text(($data['greeting'] ?? '') ?: 'Hi'), ...$intro];
        $actions = filled($data['actionText'] ?? null) && filled($data['actionUrl'] ?? null)
            ? [['label' => $text($data['actionText']), 'url' => (string) $data['actionUrl'], 'at' => count($body)]]
            : [];
        $salutation = filled($data['salutation'] ?? null) ? $text($data['salutation']) : implode("\n", app(MailFooter::class)->signOff());

        return [[...$body, ...array_map($text, $data['outroLines'] ?? []), ...($salutation === '' ? [] : [$salutation])], $actions];
    }
}
