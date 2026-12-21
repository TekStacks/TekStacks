<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Cluster;
use App\Tenancy\Tenancy;
use App\Virtualization\Clusters;
use App\Virtualization\Forms;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The current client's clusters of hypervisor hosts. Needs network.view; on every plan. */
#[Layout('layouts::tenant')]
#[Title('Clusters')]
class ClusterIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    public function table(Table $table): Table
    {
        return $table
            ->query(Cluster::query()->with('location')->withCount(['hosts', 'virtualMachines' => fn (Builder $q) => $q->active()]))
            ->defaultSort('name')
            ->recordUrl(fn (Cluster $cluster) => route('network.clusters.show', $cluster))
            ->columns([
                TextColumn::make('name')->weight('medium')->searchable()->sortable()
                    ->description(fn (Cluster $cluster) => $cluster->isArchived() ? 'Archived' : null),
                TextColumn::make('platform')->formatStateUsing(fn (Cluster $cluster) => $cluster->platformLabel()),
                TextColumn::make('location.name')->label('Location')->placeholder(''),
                TextColumn::make('hosts_count')->label('Hosts')->numeric()->sortable(),
                TextColumn::make('virtual_machines_count')->label('Virtual machines')->numeric()->sortable(),
            ])
            ->filters([
                SelectFilter::make('platform')->options(Cluster::PLATFORMS),
                TernaryFilter::make('archived')->label('Archived')->placeholder('Current only')->trueLabel('Archived only')->falseLabel('All')
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('archived_at'), false: fn (Builder $query) => $query, blank: fn (Builder $query) => $query->whereNull('archived_at')),
            ])
            ->headerActions([
                Action::make('create')->label('Add cluster')->modalWidth('2xl')
                    ->visible(fn () => auth()->user()->can('network.manage') && ! app(Tenancy::class)->viewingAllOrganizations())
                    ->schema(Forms::cluster())
                    ->action(function (array $data) {
                        $cluster = app(Clusters::class)->add(auth()->user(), $data);
                        Notification::make()->title($cluster->name.' added')->success()->send();
                        $this->redirectRoute('network.clusters.show', $cluster);
                    }),
            ])
            ->emptyStateHeading('No clusters yet')
            ->emptyStateDescription('Add each vSphere, Nutanix, Proxmox, Hyper-V or XCP-ng cluster, then its hosts: servers with a hypervisor set.');
    }

    public function render(): View
    {
        return view('livewire.network.clusters');
    }
}
