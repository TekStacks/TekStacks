<?php

namespace App\Livewire\Shell;

use App\Inbox\InboxMessages;
use App\Support\BroadcastConfig;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The mail icon left of the bell: a link to the Inbox with the person's own unread count, apart from the
 * bell's. Drawn while mail is off, or while the Inbox still has messages. Redrawn when the Inbox page opens or deletes
 * a message, when their private channel says a message was kept (broadcasting live), and every two minutes while the
 * tab is visible.
 */
class InboxIcon extends Component
{
    /** @return array<string, string> */
    public function getListeners(): array
    {
        if (! BroadcastConfig::live() || auth()->user() === null) {
            return [];
        }

        return ['echo-private:users.'.auth()->user()->public_id.',.inbox.changed' => 'refresh'];
    }

    /** Counts are read fresh on every render. */
    #[On('inbox-changed')]
    public function refresh(): void {}

    public function render(): View
    {
        $inbox = app(InboxMessages::class);
        $user = auth()->user();

        return view('livewire.shell.inbox-icon', [
            'shown' => $inbox->shownTo($user),
            'unread' => $inbox->unreadCount($user),
        ]);
    }
}
