<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Livewire\Network\Concerns\OffersToDisconnectReplaced;
use App\Models\Circuit;
use App\Models\Location;
use App\Network\Circuits;
use App\Network\NetworkForms;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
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

/** The current client's circuits: internet, MPLS, point to point and dark fiber. Needs network.view. */
#[Layout('layouts::tenant')]
#[Title('Circuits')]
class CircuitIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;
    use OffersToDisconnectReplaced;

    /** Filters can arrive in a link, such as from a location's page. */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(Circuit::query()->with(['vendor', 'aLocation', 'aAsset.location', 'zLocation', 'zAsset.location', 'privateNetwork']))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("field(status, 'active', 'planned', 'disconnected')")->orderBy('kind'))
            ->recordUrl(fn (Circuit $circuit) => route('network.circuits.show', $circuit))
            ->columns([
                TextColumn::make('vendor.name')->label('Provider')->weight('medium')->searchable()->state(fn (Circuit $circuit) => $circuit->providerName())
                    ->description(fn (Circuit $circuit) => $circuit->circuit_id),
                TextColumn::make('kind')->label('Type')->formatStateUsing(fn (Circuit $circuit) => $circuit->kindLabel())->description(fn (Circuit $circuit) => $circuit->speed),
                TextColumn::make('ends')->label('From and to')->state(fn (Circuit $circuit) => $circuit->endName('a').' to '.$circuit->endName('z')),
                TextColumn::make('status')->badge()->formatStateUsing(fn (Circuit $circuit) => $circuit->statusLabel())->color(fn (Circuit $circuit) => $circuit->statusColor()),
                TextColumn::make('monthly_cost')->label('Monthly')->money('USD')->placeholder('')->sortable(),
                TextColumn::make('circuit_id')->label('Circuit ID')->searchable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(Circuit::STATUSES),
                SelectFilter::make('kind')->label('Type')->options(Circuit::KINDS),
                SelectFilter::make('location')->label('Location')
                    ->options(fn () => Location::active()->orderBy('name')->pluck('name', 'public_id'))
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->withEndAt((int) Location::where('public_id', $data['value'])->value('id'))
                        : $query),
            ])
            ->headerActions([
                Action::make('map')->label('Circuit map')->color('gray')->url(fn () => route('network.circuit-map')),
                Action::make('create')->label('Add circuit')->modalWidth('3xl')
                    ->visible(fn () => auth()->user()->can('network.manage'))
                    ->schema(NetworkForms::circuit())
                    ->action(function (array $data) {
                        $circuit = app(Circuits::class)->add(auth()->user(), $data);
                        Notification::make()->title($circuit->label().' added')->success()->send();
                        $this->offerToDisconnectReplaced($circuit);
                    }),
            ])
            ->emptyStateHeading('No circuits yet')
            ->emptyStateDescription('Record each internet, MPLS, point to point and dark fiber circuit: who provides it, the locations it joins, and who to call.');
    }

    public function render(): View
    {
        return view('livewire.network.circuits');
    }
}
