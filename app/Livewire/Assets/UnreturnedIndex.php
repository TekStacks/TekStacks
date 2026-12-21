<?php

namespace App\Livewire\Assets;

use App\Assets\Unreturned;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Asset;
use App\Models\AssetCustody;
use App\Support\RowActions;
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

/**
 * Equipment that should have come back and has not (App\Assets\Unreturned), longest out first,
 * with Check in on each row.
 */
#[Layout('layouts::tenant')]
#[Title('Unreturned equipment')]
class UnreturnedIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    public function table(Table $table): Table
    {
        return $table
            ->query(Unreturned::query()->with(['manufacturer', 'currentCustody.employee']))
            ->defaultSort(fn (Builder $query) => $query->orderBy(
                AssetCustody::select('started_at')->whereColumn('asset_custody.asset_id', 'assets.id')->whereNull('ended_at')->latest('id')->limit(1)
            ))
            ->recordUrl(fn (Asset $asset) => route('assets.show', $asset))
            ->columns([
                TextColumn::make('asset_tag')->label('Equipment')->weight('medium')->searchable(['asset_tag', 'name', 'model', 'serial_number'])
                    ->state(fn (Asset $asset) => $asset->displayName()),
                TextColumn::make('holder')->label('Held by')->placeholder('Nobody')
                    ->state(fn (Asset $asset) => $asset->currentCustody?->employee?->name)
                    ->description(fn (Asset $asset) => $asset->currentCustody?->employee?->email),
                TextColumn::make('since')->label('Out since')
                    ->state(fn (Asset $asset) => $asset->currentCustody?->started_at?->local()->toFormattedDateString())
                    ->description(fn (Asset $asset) => $asset->currentCustody?->due_back_on ? 'Due back '.$asset->currentCustody->due_back_on->toFormattedDateString() : null),
                TextColumn::make('reasons')->label('Why')->badge()
                    ->state(fn (Asset $asset) => array_map(fn ($r) => Unreturned::REASONS[$r], Unreturned::reasons($asset)))
                    ->color(fn (string $state) => $state === Unreturned::REASONS['offboarding'] ? 'warning' : 'danger'),
                TextColumn::make('accessories')->label('Went with it')->placeholder('')
                    ->state(fn (Asset $asset) => filled($asset->currentCustody?->accessories) ? implode(', ', $asset->currentCustody->accessories) : null),
            ])
            ->filters([
                SelectFilter::make('reason')->label('Why')->options(Unreturned::REASONS)
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereIn('assets.id', Unreturned::query([$data['value']])->select('assets.id'))
                        : $query),
            ])
            ->recordActions(RowActions::icons([AssetActions::checkIn()]))
            ->emptyStateHeading('Nothing out that should be back')
            ->emptyStateDescription('Equipment shows here when the person holding it has left, a loaner is overdue, or an offboarding checklist is waiting for it.');
    }

    public function render(): View
    {
        return view('livewire.assets.unreturned');
    }
}
