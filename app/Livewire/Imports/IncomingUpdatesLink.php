<?php

namespace App\Livewire\Imports;

use App\Imports\RecordTypes;
use App\Models\IncomingUpdate;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The sidebar's Incoming updates link, with how many are waiting (pending or failed) in the client in view, of the
 * record types the person may see. It redraws when an update is applied, rejected or imported on the page, and draws
 * nothing for someone without incoming.review.
 */
class IncomingUpdatesLink extends Component
{
    public bool $active = false;

    #[On('incoming-update-resolved')]
    #[On('incoming-updates-received')]
    public function refreshCount(): void {}

    public function render(): View|string
    {
        if (! auth()->user()?->can('incoming.review')) {
            return '<div class="hidden"></div>';
        }

        return view('livewire.imports.incoming-updates-link', [
            'count' => IncomingUpdate::query()->whereIn('state', IncomingUpdate::OPEN)->whereIn('record_type', RecordTypes::viewableBy(auth()->user()))->count(),
        ]);
    }
}
