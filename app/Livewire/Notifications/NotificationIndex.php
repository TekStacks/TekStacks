<?php

namespace App\Livewire\Notifications;

use App\Filament\Action;
use App\Livewire\Concerns\OpensNotifications;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * See all, from the bell: every notification the signed in person
 * still has, newest first and paged, unread ones marked. Opening one and Mark all as read work as in the bell
 * (OpensNotifications). Pruning removes old ones (UserNotification::prunable), so the page shows what is kept. Rows are
 * keyed by public id.
 */
#[Layout('layouts::tenant')]
#[Title('Notifications')]
class NotificationIndex extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use OpensNotifications;
    use WithPagination;

    public const PER_PAGE = 20;

    /** The list is read fresh on every render. */
    public function refresh(): void {}

    public function markAllReadAction(): Action
    {
        return $this->markAllRead();
    }

    public function render(): View
    {
        return view('livewire.notifications.notification-index', [
            'notifications' => auth()->user()->inAppNotifications()->paginate(self::PER_PAGE),
        ]);
    }
}
