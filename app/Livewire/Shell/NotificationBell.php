<?php

namespace App\Livewire\Shell;

use App\Filament\Action;
use App\Livewire\Concerns\OpensNotifications;
use App\Models\UserNotification;
use App\Support\BroadcastConfig;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The bell in the app header: the signed in person's unread count and
 * newest notifications. Opening one marks it read and goes to its ticket and Mark all as read clears them
 * (OpensNotifications); See all goes to the notifications page. It redraws when their private channel says something arrived, and polls every two minutes
 * where the socket cannot connect (Reverb down, a custom domain). It holds no model or id: rows are keyed by public id.
 */
class NotificationBell extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use OpensNotifications;

    /** How many of the newest the menu lists. */
    public const SHOWN = 20;

    /** @return array<string, string> */
    public function getListeners(): array
    {
        if (! BroadcastConfig::live() || auth()->user() === null) {
            return [];
        }

        return ['echo-private:users.'.auth()->user()->public_id.',.notification.created' => 'refresh'];
    }

    /** Redrawn from the broadcast and the poll: the counts and list are read fresh on every render. */
    public function refresh(): void
    {
        unset($this->notifications, $this->unread);
    }

    /** @return Collection<int, UserNotification> */
    #[Computed]
    public function notifications(): Collection
    {
        return auth()->user()->inAppNotifications()->limit(self::SHOWN)->get();
    }

    #[Computed]
    public function unread(): int
    {
        return auth()->user()->unreadInAppNotificationCount();
    }

    public function markAllReadAction(): Action
    {
        // A menu item, so the menu's arrow keys reach it first, before the notifications.
        return $this->markAllRead()->size('xs')->extraAttributes(['role' => 'menuitem'])->visible(fn () => $this->unread > 0);
    }

    public function render(): View
    {
        return view('livewire.shell.notification-bell');
    }
}
