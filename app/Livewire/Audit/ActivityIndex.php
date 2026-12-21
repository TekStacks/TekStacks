<?php

namespace App\Livewire\Audit;

use App\Audit\Activity;
use App\Audit\ActorTypes;
use App\Audit\Changes;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Asset;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The tenant's audit log, read only. Needs audit.view. Entries are scoped to
 * the tenant like any tenant data; platform events never show here.
 */
#[Layout('layouts::tenant')]
#[Title('Activity')]
class ActivityIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    public function table(Table $table): Table
    {
        return $table
            ->query(Activity::query()->with(['causer', 'subject']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('actor')->label('Who')
                    ->state(fn (Activity $entry) => $entry->actorLabel()),
                TextColumn::make('description')->label('What')->searchable()
                    ->url(fn (Activity $entry) => $entry->subject instanceof Asset ? route('assets.show', $entry->subject) : null),
                TextColumn::make('changes')->state(fn (Activity $entry) => implode('; ', Changes::lines($entry)) ?: null)->wrap()->limit(160),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('log_name')->label('Kind')
                    ->options(fn () => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name', 'log_name')->all()),
                SelectFilter::make('actor_type')->label('Actor')
                    ->options(fn () => app(ActorTypes::class)->options()),
                Filter::make('when')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', self::startOf($d)))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->where('created_at', '<', self::startOf($d)->addDay()))),
            ])
            ->emptyStateHeading('Nothing recorded yet');
    }

    /** The start of the day picked in the company's time zone, in UTC. */
    private static function startOf(string $day): Carbon
    {
        return Carbon::parse($day, app(Tenancy::class)->tenant()->timezone ?: 'UTC')->startOfDay()->utc();
    }

    public function render(): View
    {
        return view('livewire.audit.index');
    }
}
