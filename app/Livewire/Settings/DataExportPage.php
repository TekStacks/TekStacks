<?php

namespace App\Livewire\Settings;

use App\Exports\RequestDataExport;
use App\Filament\Action;
use App\Mail\MailSwitch;
use App\Models\DataExport;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::tenant')]
#[Title('Data export')]
class DataExportPage extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public function requestAction(): Action
    {
        return Action::make('request')->label('Prepare an export')
            ->disabled(fn () => DataExport::refusal() !== null)
            ->requiresConfirmation()->modalHeading('Prepare an export?')
            ->modalDescription(fn () => 'TekStacks gathers your company\'s records into spreadsheet files and '.(MailSwitch::on() ? 'emails you a link' : 'shows the download on this page').' when they are ready. You can ask once a week.')
            ->schema([Checkbox::make('include_files')->label('Include uploaded files')
                ->helperText('Adds the files and documentation attachments themselves, named by their id. A large library makes a large download.'),
                Checkbox::make('leave_out_former')->label('Leave out former records')->default(false)
                    ->helperText('Leaves out people who left, disposed equipment, and canceled, decommissioned and archived records. Leave it off for a full copy, for a backup or an audit.')])
            ->modalSubmitActionLabel('Prepare it')
            ->action(function (array $data, RequestDataExport $request) {
                if ($refusal = DataExport::refusal()) {
                    Notification::make()->title($refusal)->warning()->send();

                    return;
                }
                $request(auth()->user(), (bool) ($data['include_files'] ?? false), (bool) ($data['leave_out_former'] ?? false));
                Notification::make()->title('Preparing your export')->body(MailSwitch::on() ? 'We will email you when it is ready.' : 'It shows here when it is ready.')->success()->send();
            });
    }

    public function render(): View
    {
        return view('livewire.settings.data-export', [
            'latest' => DataExport::with('requestedBy')->latest('id')->first(),
            'refusal' => DataExport::refusal(),
            'mailOff' => MailSwitch::off(),
        ]);
    }
}
