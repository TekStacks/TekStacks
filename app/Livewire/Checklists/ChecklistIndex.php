<?php

namespace App\Livewire\Checklists;

use App\Checklists\Checklists;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Asset;
use App\Models\Checklist;
use App\Models\ChecklistTemplate;
use App\Models\Employee;
use App\Models\User;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The current client's checklists, open ones first. */
#[Layout('layouts::tenant')]
#[Title('Checklists')]
class ChecklistIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    private static function template(?string $publicId): ?ChecklistTemplate
    {
        return $publicId ? ChecklistTemplate::active()->where('public_id', $publicId)->first() : null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Checklist::query()->with(['subject', 'assignee'])
                ->withCount(['items', 'items as done_count' => fn ($q) => $q->whereNotNull('done_at')]))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('cancelled_at is not null')->orderByRaw('completed_at is not null')
                ->orderByRaw('due_on is null')->orderBy('due_on')->orderByDesc('id'))
            ->recordUrl(fn (Checklist $checklist) => route('checklists.show', $checklist))
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium')->description(fn (Checklist $checklist) => $checklist->subjectName()),
                TextColumn::make('progress')->label('Done')->state(fn (Checklist $checklist) => $checklist->progressLine()),
                TextColumn::make('due_on')->label('Due')->date()->placeholder('')
                    ->color(fn (Checklist $checklist) => $checklist->isOverdue() ? 'danger' : null),
                TextColumn::make('assignee.name')->label('For')->placeholder('Anyone'),
                TextColumn::make('state')->label('')->badge()
                    ->state(fn (Checklist $checklist) => Checklist::STATES[$checklist->state()])
                    ->color(fn (Checklist $checklist) => match ($checklist->state()) {
                        'done' => 'success', 'cancelled' => 'gray', default => 'warning'
                    }),
            ])
            ->filters([
                SelectFilter::make('state')->options(Checklist::STATES)->default('open')
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->inState($data['value']) : $query),
            ])
            ->headerActions([
                Action::make('start')->label('Start checklist')
                    ->visible(fn () => auth()->user()->can('checklists.manage') && ! app(Tenancy::class)->viewingAllOrganizations())
                    ->schema([
                        Select::make('template_id')->label('Checklist')->required()->live()
                            ->options(fn () => ChecklistTemplate::active()->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', app(Tenancy::class)->organization()->getKey()))
                                ->orderBy('sort')->orderBy('name')->pluck('name', 'public_id'))
                            ->afterStateUpdated(fn ($set) => $set('subject', null)),
                        Select::make('subject')->required()->searchable()
                            ->label(fn (Get $get) => self::template($get('template_id'))?->applies_to === 'asset' ? 'Equipment' : 'Employee')
                            ->visible(fn (Get $get) => self::template($get('template_id')) !== null)
                            ->getSearchResultsUsing(fn (string $search, Get $get) => self::template($get('template_id'))?->applies_to === 'asset'
                                ? Asset::active()->with('manufacturer')->where(fn ($q) => $q->where('asset_tag', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")->orWhere('serial_number', 'like', "%{$search}%")->orWhere('model', 'like', "%{$search}%"))
                                    ->orderBy('asset_tag')->limit(20)->get()->mapWithKeys(fn (Asset $a) => [$a->public_id => $a->displayName()])
                                : Employee::where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                                    ->orderBy('name')->limit(20)->pluck('name', 'public_id'))
                            ->getOptionLabelUsing(fn ($value) => Employee::where('public_id', $value)->value('name') ?? Asset::where('public_id', $value)->first()?->displayName()),
                        DatePicker::make('due_on')->label('Due'),
                        Select::make('assigned_to_user_id')->label('For')->placeholder('Anyone')
                            ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->get()->filter->can('checklists.manage')->pluck('name', 'public_id'))
                            ->publicIds(User::class),
                    ])
                    ->modalSubmitActionLabel('Start')
                    ->action(function (array $data) {
                        $template = self::template($data['template_id']);
                        $subject = $template?->applies_to === 'asset'
                            ? Asset::where('public_id', $data['subject'])->firstOrFail()
                            : Employee::where('public_id', $data['subject'])->firstOrFail();
                        $checklist = app(Checklists::class)->start(auth()->user(), $template, $subject, $data['due_on'] ?? null, $data['assigned_to_user_id'] ?? null);
                        $this->redirectRoute('checklists.show', $checklist);
                    }),
            ])
            ->emptyStateHeading('No checklists here')
            ->emptyStateDescription('Start one from an employee\'s or a computer\'s page, or with Start checklist. The steps come from your templates under Configure.');
    }

    public function render(): View
    {
        return view('livewire.checklists.index');
    }
}
