<?php

namespace App\Livewire\Docs;

use App\Docs\SavePage;
use App\Models\DocPage;
use App\Tenancy\ReadOnlyInClient;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/** Takes a page dropped in the page tree and hands it to the write class. A refusal shows as a notification. */
trait DropsPages
{
    /**
     * @param  string  $page  the public id of the dragged page
     * @param  ?string  $parent  the public id of the page it goes under, null for the top of its space
     * @param  ?string  $before  the public id of the page it goes in front of, null for last
     */
    public function dropPage(string $page, ?string $parent, ?string $before): void
    {
        $find = fn (?string $id) => $id === null ? null : DocPage::where('public_id', $id)->firstOrFail();
        // The open page itself, when that is the one dragged, so the screen redraws from where it is now.
        $open = $this->page ?? null;
        $dragged = $open?->public_id === $page ? $open : $find($page);

        try {
            app(SavePage::class)->reorder(auth()->user(), $dragged, $find($parent), $find($before));
        } catch (ValidationException|ReadOnlyInClient $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
