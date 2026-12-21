<?php

namespace App\Livewire\Shell;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The app's sidebar as a component, so a change that adds or removes menus (clients turned on, the Vault turned on)
 * redraws it without a page load. Anything that changes the navigation dispatches `navigation-changed`.
 */
class Sidebar extends Component
{
    #[On('navigation-changed')]
    public function refresh(): void {}

    public function render(): View
    {
        return view('livewire.shell.sidebar');
    }
}
