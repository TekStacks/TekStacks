<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Location;
use App\Models\Vlan;
use App\Network\NetworkForms;
use App\Network\Placement;
use App\Network\Vlans;
use App\Support\RowActions;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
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

/** The current client's VLANs. Needs network.view; changing them, network.manage. */
#[Layout('layouts::tenant')]
#[Title('VLANs')]
class VlanIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** Filters can arrive in a link, such as from a location's page. */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public function table(Table $table): Table
    {
        $manage = fn () => auth()->user()->can('network.manage');

        return $table
            ->query(Vlan::query()->with('locations')->withCount(['subnets', 'untaggedPorts', 'taggedPorts']))
            ->defaultSort('number')
            ->columns([
                TextColumn::make('number')->sortable()->searchable(),
                TextColumn::make('name')->searchable()->weight('medium')->description(fn (Vlan $vlan) => str($vlan->description)->limit(90)),
                TextColumn::make('locations')->label('Locations')->state(fn (Vlan $vlan) => Placement::names($vlan->locations))->wrap(),
                TextColumn::make('subnets_count')->label('Subnets')->sortable(),
                TextColumn::make('ports')->label('Ports')->state(fn (Vlan $vlan) => $vlan->untagged_ports_count + $vlan->tagged_ports_count)
                    ->tooltip('Ports carrying it untagged or tagged. Trunks that tag every VLAN are listed under the ports button.'),
            ])
            ->filters([
                SelectFilter::make('location_id')->label('Location')
                    ->options(fn () => Location::active()->orderBy('name')->pluck('name', 'public_id'))
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->atLocation(Location::withoutGlobalScope(OrganizationScope::class)->where('public_id', (string) $data['value'])->first()) : $query),
            ])
            ->headerActions([
                Action::make('create')->label('Add VLAN')->modalWidth('xl')
                    ->visible(fn () => $manage() && ! app(Tenancy::class)->viewingAllOrganizations())
                    ->schema(NetworkForms::vlan())
                    ->action(function (array $data) {
                        $vlan = app(Vlans::class)->add(auth()->user(), $data);
                        Notification::make()->title("VLAN {$vlan->label()} added")->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('ports')->icon('heroicon-o-arrows-right-left')->tooltip('Ports carrying it')
                    ->modalHeading(fn (Vlan $vlan) => 'Ports carrying VLAN '.$vlan->label())
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Vlan $vlan) => view('livewire.network.vlan-ports', ['vlan' => $vlan, 'ports' => $vlan->carriedBy()])),
                Action::make('edit')->icon('heroicon-o-pencil-square')->modalWidth('xl')->visible($manage)
                    ->schema(fn (Vlan $vlan) => NetworkForms::vlan($vlan))
                    ->fillForm(fn (Vlan $vlan) => [...$vlan->only(['number', 'name', 'description']), 'location_ids' => NetworkForms::locationsFill($vlan)])
                    ->action(fn (Vlan $vlan, array $data) => app(Vlans::class)->save(auth()->user(), $vlan, $data)),
                Action::make('delete')->icon('heroicon-o-trash')->color('danger')->visible($manage)
                    ->requiresConfirmation()
                    ->modalHeading(fn (Vlan $vlan) => 'Delete VLAN '.$vlan->label().'?')
                    ->modalDescription('Subnets on it stay, without a VLAN. The activity log keeps its history.')
                    ->modalSubmitActionLabel('Delete')
                    ->action(function (Vlan $vlan) {
                        app(Vlans::class)->delete(auth()->user(), $vlan);
                        Notification::make()->title('VLAN deleted')->success()->send();
                    }),
            ]))
            ->emptyStateHeading('No VLANs yet')
            ->emptyStateDescription('Record each VLAN: its number, what it is for, and the locations it reaches.');
    }

    public function render(): View
    {
        return view('livewire.network.vlans');
    }
}
