<?php

namespace App\Livewire\Settings;

use App\Install\ReleaseCheck;
use App\Install\SaveReleaseCheck;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::tenant')]
#[Title('Updates')]
class UpdateSettings extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(ReleaseCheck $check): void
    {
        abort_unless($check->offered(), 404);
        $this->authorize('settings.manage');
        $this->form->fill(['release_check' => $check->on()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Toggle::make('release_check')->label('Check for new releases')
                ->helperText('Once a day TekStacks sends the version it runs, and nothing else, to tekstacks.org. When a newer release is out, Admins see a notice naming it. Off, nothing is sent.'),
        ]);
    }

    public function save(SaveReleaseCheck $writes): void
    {
        $on = (bool) $this->form->getState()['release_check'];
        $writes->save(auth()->user(), $on);

        Notification::make()->title('Saved')->body($on ? 'TekStacks checks for new releases once a day.' : 'The release check is off.')->success()->send();
    }

    public function render(): View
    {
        return view('livewire.settings.updates');
    }
}
