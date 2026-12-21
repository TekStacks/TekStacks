<?php

namespace App\Livewire\Docs;

use App\Docs\SavePage;
use App\Filament\Action;
use Closure;
use Filament\Notifications\Notification;

/**
 * Pin and Unpin on a documentation page and on its row in a folder view, through SavePage::pin. Each shows
 * only to someone with docs.manage, and only the one that changes the page.
 */
class PinAction
{
    /** $page returns the page from the action's arguments. */
    public static function make(Action $action, Closure $page, bool $pin = true): Action
    {
        return $action
            ->visible(fn (array $arguments) => auth()->user()->can('docs.manage') && ($found = $page($arguments)) !== null && $found->pinned !== $pin)
            ->action(function (array $arguments, SavePage $save) use ($page, $pin) {
                $save->pin(auth()->user(), $page($arguments) ?? abort(404), $pin);
                Notification::make()->title($pin ? 'Pinned' : 'Unpinned')->success()->send();
            });
    }
}
