<?php

namespace App\Livewire\Docs;

use App\Docs\SavePage;
use App\Filament\Action;
use Closure;
use Filament\Notifications\Notification;
use Livewire\Component;

/**
 * Pin and Unpin on a documentation page, through SavePage::pin. Each shows only to someone with docs.manage, never on
 * a home page, and only the one that changes the page. An archived page offers no Pin.
 */
class PinAction
{
    /** $page returns the page from the action's arguments. */
    public static function make(Action $action, Closure $page, bool $pin = true): Action
    {
        return $action
            ->visible(fn (array $arguments) => auth()->user()->can('docs.manage') && ($found = $page($arguments)) !== null && $found->pinned !== $pin
                && ! ($pin && $found->archived_at !== null) && ! $found->isHome())
            ->action(function (array $arguments, SavePage $save, Component $livewire) use ($page, $pin) {
                $pinned = $save->pin(auth()->user(), $page($arguments) ?? abort(404), $pin);
                Notification::make()->title($pin ? 'Pinned' : 'Unpinned')
                    ->body($pin ? 'Listed on the home page of '.$pinned->space->name.'.' : null)->success()->send();
                $livewire->dispatch('page-pinned');
            });
    }
}
