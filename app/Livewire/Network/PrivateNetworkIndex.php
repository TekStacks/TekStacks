<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\PrivateNetwork;
use App\Network\NetworkForms;
use App\Network\PrivateNetworks;
use App\Support\RowActions;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The current client's private networks, with the locations and circuits on each. Needs network.view; changing them, network.manage. */
#[Layout('layouts::tenant')]
#[Title('Private networks')]
class PrivateNetworkIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** A search can arrive in a link. */
    #[Url]
    public $tableSearch = '';

    public function table(Table $table): Table
    {
        $manage = fn () => auth()->user()->can('network.manage');

        return $table
            ->query(PrivateNetwork::query()->with(['circuits.vendor', 'circuits.aLocation', 'circuits.aAsset.location', 'circuits.zLocation', 'circuits.zAsset.location'])->withCount('circuits'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium')->description(fn (PrivateNetwork $network) => str($network->notes)->limit(90)),
                TextColumn::make('kind')->label('Type')->formatStateUsing(fn (PrivateNetwork $network) => $network->kindLabel()),
                TextColumn::make('locations')->label('Locations')->state(fn (PrivateNetwork $network) => $network->locations()->implode('name', ', ') ?: null)->placeholder('None')->wrap(),
                TextColumn::make('circuits_count')->label('Circuits')->sortable(),
            ])
            ->headerActions([
                Action::make('create')->label('Add private network')->modalWidth('xl')
                    ->visible($manage)
                    ->schema(NetworkForms::privateNetwork())
                    ->action(function (array $data) {
                        $network = app(PrivateNetworks::class)->add(auth()->user(), $data);
                        Notification::make()->title("{$network->name} added")->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('circuits')->label('Circuits on it')->icon('heroicon-o-arrows-right-left')
                    ->modalHeading(fn (PrivateNetwork $network) => 'Circuits on '.$network->name)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (PrivateNetwork $network) => view('livewire.network.private-network-circuits', ['network' => $network])),
                Action::make('edit')->icon('heroicon-o-pencil-square')->modalWidth('xl')->visible($manage)
                    ->schema(fn (PrivateNetwork $network) => NetworkForms::privateNetwork($network))
                    ->fillForm(fn (PrivateNetwork $network) => $network->only(['name', 'kind', 'notes']))
                    ->action(function (PrivateNetwork $network, array $data) {
                        app(PrivateNetworks::class)->save(auth()->user(), $network, $data);
                        Notification::make()->title('Saved')->success()->send();
                    }),
                Action::make('delete')->icon('heroicon-o-trash')->color('danger')->visible($manage)
                    ->requiresConfirmation()
                    ->modalHeading(fn (PrivateNetwork $network) => 'Delete '.$network->name.'?')
                    ->modalDescription('Its circuits stay, and no longer name it. The activity log keeps its history.')
                    ->modalSubmitActionLabel('Delete')
                    ->action(function (PrivateNetwork $network) {
                        app(PrivateNetworks::class)->delete(auth()->user(), $network);
                        Notification::make()->title('Private network deleted')->success()->send();
                    }),
            ]))
            ->emptyStateHeading('No private networks yet')
            ->emptyStateDescription('Name each MPLS or VPLS network your locations share, then pick it on every circuit into it.');
    }

    public function render(): View
    {
        return view('livewire.network.private-networks');
    }
}
