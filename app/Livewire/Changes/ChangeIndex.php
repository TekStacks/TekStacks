<?php

namespace App\Livewire\Changes;

use App\Changes\TargetKinds;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Change;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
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
use Livewire\Component;

/** Change management: the current client's changes, newest first. Needs changes.view. */
#[Layout('layouts::tenant')]
#[Title('Change management')]
class ChangeIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    public function table(Table $table): Table
    {
        return $table
            ->query(Change::query()->with(['doneBy'])->withCount('targets'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('coalesce(done_at, planned_for, created_at) desc'))
            ->recordUrl(fn (Change $change) => route('changes.show', $change))
            ->columns([
                TextColumn::make('title')->searchable(['title', 'reason'])->weight('medium')->wrap()
                    ->description(fn (Change $change) => str($change->reason)->limit(90)),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => Change::STATUSES[$state] ?? $state)
                    ->color(fn (Change $change) => $change->statusColor()),
                TextColumn::make('when')->label('When')->state(fn (Change $change) => $change->when())->dateTime('M j, Y g:i A')->placeholder('Not scheduled'),
                TextColumn::make('doneBy.name')->label('By')->placeholder('Nobody yet'),
                TextColumn::make('targets_count')->label('Touched')->formatStateUsing(fn (int $state) => trans_choice(':count thing|:count things', $state)),
            ])
            ->filters([
                SelectFilter::make('status')->options(Change::STATUSES),
                SelectFilter::make('kind')->label('Touched')
                    ->options(collect(TargetKinds::options())->collapse()->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('targets', fn ($q) => $q->where('kind', $data['value'])) : $query),
            ])
            ->headerActions([
                Action::make('create')->label('Record a change')
                    ->visible(fn () => auth()->user()->can('changes.manage'))
                    ->url(fn () => route('changes.create')),
            ])
            ->emptyStateHeading('No changes recorded yet')
            ->emptyStateDescription(fn () => 'Record each change made to '.(app(Tenancy::class)->tenant()->managesClients() ? 'this client\'s' : 'your').' systems: what, why, who asked, and how to undo it.');
    }

    public function render(): View
    {
        return view('livewire.changes.index');
    }
}
