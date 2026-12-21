<?php

namespace App\Livewire\Settings;

use App\Backup\NightlyBackup;
use App\Backup\SaveNightlyBackup;
use App\Console\Commands\TekStacksBackup;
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

/**
 * Administration, Backups: whether the install takes its nightly tekstacks:backup. Needs settings.manage, and
 * the switch offered (NightlyBackup), which only the core's single company resolver does. Saving goes through
 * SaveNightlyBackup.
 */
#[Layout('layouts::tenant')]
#[Title('Backups')]
class BackupSettings extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(NightlyBackup $nightly): void
    {
        abort_unless($nightly->offered(), 404);
        $this->authorize('settings.manage');
        $this->form->fill(['nightly' => $nightly->on()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Toggle::make('nightly')->label('Back up every night')
                ->helperText('At 03:00 UTC TekStacks writes one archive to the backups folder and keeps the newest '.TekStacksBackup::KEEP.'. Off, nothing is backed up unless you run the backup command yourself.'),
        ]);
    }

    public function save(SaveNightlyBackup $writes): void
    {
        $on = (bool) $this->form->getState()['nightly'];
        $writes->save(auth()->user(), $on);

        Notification::make()->title('Saved')->body($on ? 'TekStacks backs up every night.' : 'The nightly backup is off.')->success()->send();
    }

    public function render(): View
    {
        return view('livewire.settings.backups', ['folder' => (string) config('filesystems.backup_path')]);
    }
}
