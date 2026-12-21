<?php

namespace App\Livewire\Changes;

use App\Changes\SaveChange;
use App\Changes\TargetKinds;
use App\Features\Feature;
use App\Forms\Components\MarkdownField;
use App\Models\Change;
use App\Models\ChangeFile;
use App\Models\Employee;
use App\Models\File;
use App\Models\User;
use App\Tenancy\Tenancy;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Recording or editing a change. Needs changes.manage. */
#[Layout('layouts::tenant')]
class ChangeEditor extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public ?Change $change = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(?Change $change = null): void
    {
        $this->change = $change?->exists ? $change->load(['targets.subject', 'files.file']) : null;

        if ($this->change === null && app(Tenancy::class)->viewingAllOrganizations()) {
            Notification::make()->title('Pick a client in the switcher first')->warning()->send();
            $this->redirectRoute('changes.index');

            return;
        }

        $c = $this->change;
        $this->form->fill($c ? [
            ...$c->only(['title', 'reason', 'ticket_url', 'description', 'rollback', 'status', 'requested_by_text']),
            'planned_for' => $c->planned_for?->toDateTimeString(),
            'done_at' => $c->done_at?->toDateTimeString(),
            'requested_by' => $c->requestedByEmployee?->public_id ?? $c->requestedByUser?->public_id,
            'done_by' => $c->doneBy?->public_id,
            'targets' => $c->targets->map(fn ($t) => ['kind' => $t->kind, 'record' => $t->subject?->public_id, 'label' => $t->subject ? null : $t->label])->all(),
            'files' => $c->files->map(fn ($f) => ['file' => $f->file?->public_id, 'role' => $f->role])->filter(fn ($f) => $f['file'])->values()->all(),
        ] : ['status' => 'done', 'done_by' => auth()->user()->public_id, 'done_at' => now()->toDateTimeString(), 'targets' => []]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                TextInput::make('title')->required()->maxLength(255)->placeholder('Allowed RDP from the Denver office to the file server'),
                Textarea::make('reason')->label('Why')->required()->rows(2)->placeholder('The Denver team works from the shared drive.'),
                TextInput::make('ticket_url')->label('Request ticket')->url()->maxLength(2048)->placeholder('https://help.example.com/tickets/1234')
                    ->helperText('The ticket where this change was first asked for.'),
                Grid::make(3)->schema([
                    Select::make('status')->options(Change::STATUSES)->required()->selectablePlaceholder(false)->live(),
                    DateTimePicker::make('planned_for')->label('Planned for')->seconds(false),
                    DateTimePicker::make('done_at')->label('Done at')->seconds(false)->visible(fn (Get $get) => $get('status') !== 'planned'),
                ]),
                Grid::make(3)->schema([
                    Select::make('requested_by')->label('Asked by')->searchable()->placeholder('Nobody in TekStacks')
                        ->options(fn () => [
                            'Employees' => Employee::current()->orderBy('name')->pluck('name', 'public_id')->all(),
                            'Users' => User::whereNull('deactivated_at')->orderBy('name')->pluck('name', 'public_id')->all(),
                        ]),
                    TextInput::make('requested_by_text')->label('Or in words')->maxLength(255)->placeholder('The CFO, by phone'),
                    Select::make('done_by')->label('Done by')->searchable()
                        ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->pluck('name', 'public_id')->all()),
                ]),
            ]),
            Section::make('What it touched')->schema([
                Repeater::make('targets')->hiddenLabel()->addActionLabel('Add something it touched')->columns(2)->defaultItems(0)
                    ->schema([
                        Select::make('kind')->label('Kind')->options(TargetKinds::options())->required()->live(),
                        Select::make('record')->label('Which')->searchable()
                            ->visible(fn (Get $get) => TargetKinds::isRecord($get('kind')))
                            ->options(fn (Get $get) => TargetKinds::isRecord($get('kind')) ? TargetKinds::choices($get('kind')) : []),
                        TextInput::make('label')->label('Name')->maxLength(255)->placeholder('Finance-RW, \\\\fs01\\finance')
                            ->visible(fn (Get $get) => filled($get('kind')) && ! TargetKinds::isRecord($get('kind'))),
                    ]),
            ]),
            Section::make('Files')->description('Configs or exports from Files, such as a backup taken before a firmware update and the config after it.')->schema([
                Repeater::make('files')->hiddenLabel()->addActionLabel('Attach a file')->columns(2)->defaultItems(0)
                    ->schema([
                        Select::make('file')->label('File')->required()->searchable()
                            ->options(fn () => File::active()->orderBy('name')->pluck('name', 'public_id')->all()),
                        Select::make('role')->label('Is')->options(ChangeFile::ROLES)->default('before')->required()->selectablePlaceholder(false),
                    ]),
            ])->visible(fn () => app(Tenancy::class)->tenant()->hasFeature(Feature::Files) && auth()->user()->can('files.view')),
            Section::make('Details')->schema([
                MarkdownField::make('description')->label('What was done')->helperText('Steps, commands, screenshots of the before and after. [[references]] link to equipment, people, places and pages.'),
                Textarea::make('rollback')->label('How to undo it')->rows(3),
            ]),
        ]);
    }

    public function save(SaveChange $save)
    {
        $change = $save(auth()->user(), $this->change, $this->form->getState(), auth()->user());
        Notification::make()->title('Saved')->success()->send();

        return redirect()->route('changes.show', $change);
    }

    public function render(): View
    {
        return view('livewire.changes.editor')->title($this->change ? 'Edit change' : 'Record a change');
    }
}
