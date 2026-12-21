<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Location;
use App\Models\Subnet;
use App\Models\Vlan;
use App\Network\NetworkForms;
use App\Network\Placement;
use App\Network\Subnets;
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

/** The current client's subnets and how full each is. Needs network.view. */
#[Layout('layouts::tenant')]
#[Title('Subnets')]
class SubnetIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** Filters can arrive in a link, such as from a location's page. */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(Subnet::query()->with(['locations', 'vlan.locations'])->withCount('addresses'))
            ->defaultSort(fn (Builder $query) => $query->orderBy('version')->orderBy('range_start')->orderBy('prefix'))
            ->recordUrl(fn (Subnet $subnet) => route('network.subnets.show', $subnet))
            ->columns([
                TextColumn::make('network')->searchable(['network', 'name'])->weight('medium')->description(fn (Subnet $subnet) => $subnet->name),
                TextColumn::make('vlan.number')->label('VLAN')->formatStateUsing(fn (Subnet $subnet) => $subnet->vlan?->label())->placeholder('None'),
                TextColumn::make('is_private')->label('Type')->badge()->sortable()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Private' : 'Public')->color(fn (bool $state) => $state ? 'gray' : 'info'),
                TextColumn::make('locations')->label('Locations')->state(fn (Subnet $subnet) => Placement::names($subnet->effectiveLocations()))->wrap(),
                TextColumn::make('gateway')->placeholder('None'),
                TextColumn::make('addresses_count')->label('Recorded')->sortable()
                    ->formatStateUsing(fn (Subnet $subnet) => $subnet->fillLine()),
            ])
            ->filters([
                SelectFilter::make('location_id')->label('Location')
                    ->options(fn () => Location::active()->orderBy('name')->pluck('name', 'public_id'))
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->atLocation(Location::withoutGlobalScope(OrganizationScope::class)->where('public_id', (string) $data['value'])->first()) : $query),
                SelectFilter::make('type')->label('Public or private')->options(['public' => 'Public', 'private' => 'Private'])
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->where('is_private', $data['value'] === 'private') : $query),
                SelectFilter::make('vlan_id')->label('VLAN')
                    ->options(fn () => Vlan::orderBy('number')->get()->mapWithKeys(fn (Vlan $v) => [$v->public_id => $v->label()]))->publicIds(Vlan::class, 'vlan_id'),
            ])
            ->headerActions([
                Action::make('create')->label('Add subnet')->modalWidth('2xl')
                    ->visible(fn () => auth()->user()->can('network.manage') && ! app(Tenancy::class)->viewingAllOrganizations())
                    ->schema(NetworkForms::subnet())
                    ->action(function (array $data) {
                        $subnet = app(Subnets::class)->add(auth()->user(), $data);
                        Notification::make()->title("{$subnet->network} added")->success()->send();
                        $this->redirectRoute('network.subnets.show', $subnet);
                    }),
            ])
            ->emptyStateHeading('No subnets yet')
            ->emptyStateDescription('Record each network: its range, gateway, DNS and DHCP pool, then the addresses in use.');
    }

    public function render(): View
    {
        return view('livewire.network.subnets');
    }
}
