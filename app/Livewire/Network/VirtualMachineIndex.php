<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Cluster;
use App\Models\VirtualMachine;
use App\Tenancy\Tenancy;
use App\Virtualization\Forms;
use App\Virtualization\VirtualMachines;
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

/**
 * The current client's virtual machines and virtual appliances, beside subnets and
 * racks in Network. Decommissioned ones are left out unless the status filter asks. Needs network.view; on every plan.
 */
#[Layout('layouts::tenant')]
#[Title('Virtual machines')]
class VirtualMachineIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** Filters can arrive in a link, such as from a cluster's page. */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(VirtualMachine::query()->with(['cluster', 'host', 'addresses']))
            ->defaultSort('name')
            ->recordUrl(fn (VirtualMachine $vm) => route('network.vms.show', $vm))
            ->columns([
                TextColumn::make('name')->weight('medium')->searchable(['name', 'hostname', 'os'])->sortable()
                    ->description(fn (VirtualMachine $vm) => $vm->kind === 'appliance' ? 'Virtual appliance' : $vm->hostname),
                TextColumn::make('status')->badge()->formatStateUsing(fn (VirtualMachine $vm) => $vm->statusLabel())->color(fn (VirtualMachine $vm) => $vm->statusColor()),
                TextColumn::make('place')->label('Cluster and host')->state(fn (VirtualMachine $vm) => $vm->placeLine()),
                TextColumn::make('os')->label('Operating system')->state(fn (VirtualMachine $vm) => $vm->osLine())->placeholder(''),
                TextColumn::make('size')->label('Size')->state(fn (VirtualMachine $vm) => $vm->sizeLine())->placeholder(''),
                TextColumn::make('addresses')->label('Addresses')->fontFamily('mono')->placeholder('')
                    ->state(fn (VirtualMachine $vm) => $vm->addresses->sortBy('packed')->pluck('address')->join(', ') ?: null),
            ])
            ->filters([
                SelectFilter::make('status')->options(VirtualMachine::STATUSES)->placeholder('Active and inactive')
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->where('status', $data['value']) : $query->active()),
                SelectFilter::make('kind')->options(VirtualMachine::KINDS),
                SelectFilter::make('cluster')->label('Cluster')
                    ->options(fn () => Cluster::query()->orderBy('name')->pluck('name', 'public_id'))
                    ->publicIds(Cluster::class, 'cluster_id'),
            ])
            ->headerActions([
                Action::make('create')->label('Add virtual machine')->modalWidth('4xl')
                    ->visible(fn () => auth()->user()->can('network.manage') && ! app(Tenancy::class)->viewingAllOrganizations())
                    ->schema(Forms::virtualMachine())
                    ->action(function (array $data) {
                        $vm = app(VirtualMachines::class)->add(auth()->user(), $data);
                        Notification::make()->title($vm->name.' added')->success()->send();
                        $this->redirectRoute('network.vms.show', $vm);
                    }),
            ])
            ->emptyStateHeading('No virtual machines yet')
            ->emptyStateDescription('Record each virtual machine and virtual appliance: its cluster or host, operating system, size and addresses.');
    }

    public function render(): View
    {
        return view('livewire.network.virtual-machines');
    }
}
