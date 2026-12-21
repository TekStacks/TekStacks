<?php

namespace App\Livewire\Configure;

use App\Checklists\ChecklistTemplates;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\ChecklistTemplate;
use App\Models\Organization;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The company's checklist templates: computer setup, onboarding,
 * offboarding and any it adds. Needs checklists.templates.
 */
#[Layout('layouts::tenant')]
#[Title('Checklist templates')]
class ChecklistTemplateIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** @return list<\Filament\Schemas\Components\Component> */
    private static function fields(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder('Laptop return'),
                Select::make('applies_to')->label('For')->options(ChecklistTemplate::APPLIES_TO)->required()->default('employee')->selectablePlaceholder(false)->live(),
            ]),
            Textarea::make('description')->rows(2)->maxLength(1000),
            Toggle::make('collect_equipment')->label('List their equipment to collect')
                ->helperText('Adds a step for each piece of equipment the employee has when it starts.')
                ->visible(fn (Get $get) => $get('applies_to') === 'employee'),
            Select::make('organization_id')->label('Only for client')->placeholder('Every client')
                ->options(fn () => Organization::orderBy('name')->pluck('name', 'public_id'))->publicIds(Organization::class)
                ->visible(fn () => app(Tenancy::class)->tenant()->managesClients()),
            Repeater::make('steps')->required()->minItems(1)->reorderable()->collapsible()->cloneable()
                ->itemLabel(fn (array $state) => $state['title'] ?? null)
                ->addActionLabel('Add step')
                ->schema([
                    TextInput::make('title')->label('Step')->required()->maxLength(255),
                    Textarea::make('details')->label('How, or where')->rows(2)->maxLength(2000),
                    Select::make('does')->label('When ticked')->placeholder('Nothing else')->options(ChecklistTemplate::STEP_EFFECTS)
                        ->visible(fn (Get $get) => $get('../../applies_to') === 'asset'),
                ]),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ChecklistTemplate::query()->with('organization'))
            ->defaultSort(fn ($query) => $query->orderByRaw('archived_at is not null')->orderBy('sort')->orderBy('name'))
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->weight('medium')->description(fn (ChecklistTemplate $template) => $template->description),
                TextColumn::make('applies_to')->label('For')->state(fn (ChecklistTemplate $template) => $template->appliesToLabel())
                    ->description(fn (ChecklistTemplate $template) => $template->collect_equipment ? 'Lists their equipment' : null),
                TextColumn::make('steps')->label('Steps')->state(fn (ChecklistTemplate $template) => count($template->steps ?? [])),
                TextColumn::make('organization.name')->label('Client')->placeholder('Every client')
                    ->visible(fn () => app(Tenancy::class)->tenant()->managesClients()),
                TextColumn::make('archived_at')->label('State')->badge()
                    ->state(fn (ChecklistTemplate $template) => $template->archived_at ? 'Archived' : 'Active')
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'gray'),
            ])
            ->headerActions([
                Action::make('create')->label('Add template')->modalWidth('3xl')
                    ->schema(self::fields())
                    ->fillForm(['applies_to' => 'employee', 'steps' => [['title' => null, 'details' => null]]])
                    ->action(function (array $data) {
                        $template = app(ChecklistTemplates::class)->save(auth()->user(), null, $data);
                        Notification::make()->title($template->name.' added')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('edit')->icon('heroicon-o-pencil-square')->modalWidth('3xl')
                    ->modalDescription('Checklists already started keep the steps they started with.')
                    ->schema(self::fields())
                    ->fillForm(fn (ChecklistTemplate $template) => $template->only(['name', 'description', 'applies_to', 'collect_equipment', 'steps', 'organization_id']))
                    ->action(function (ChecklistTemplate $template, array $data) {
                        app(ChecklistTemplates::class)->save(auth()->user(), $template, $data);
                        Notification::make()->title('Saved')->success()->send();
                    }),
                Action::make('copy')->label('Make a copy')->icon('heroicon-o-document-duplicate')
                    ->action(function (ChecklistTemplate $template) {
                        $copy = app(ChecklistTemplates::class)->copy(auth()->user(), $template);
                        Notification::make()->title($copy->name.' added')->success()->send();
                    }),
                Action::make('archive')->icon('heroicon-o-archive-box')->color('gray')
                    ->requiresConfirmation()->modalDescription('It stops being offered. Checklists started from it are kept.')
                    ->visible(fn (ChecklistTemplate $template) => $template->archived_at === null)
                    ->action(fn (ChecklistTemplate $template) => app(ChecklistTemplates::class)->archive(auth()->user(), $template)),
                Action::make('restore')->icon('heroicon-o-arrow-path')
                    ->visible(fn (ChecklistTemplate $template) => $template->archived_at !== null)
                    ->action(fn (ChecklistTemplate $template) => app(ChecklistTemplates::class)->archive(auth()->user(), $template, false)),
            ]));
    }

    /** Dragging rows: the order goes through ChecklistTemplates, by public id, instead of Filament's own update. */
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        if (! $this->getTable()->isReorderable()) {
            return;
        }

        $templates = ChecklistTemplate::whereIn('public_id', array_map('strval', $order))->get()->keyBy('public_id');
        app(ChecklistTemplates::class)->reorder(auth()->user(), array_values(array_filter(array_map(fn ($id) => $templates[$id] ?? null, $order))));
    }

    public function render(): View
    {
        return view('livewire.configure.checklist-templates');
    }
}
