<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\IpAddress;
use App\Models\IpRange;
use App\Models\Subnet;
use App\Network\Cidr;
use App\Network\NetworkForms;
use App\Network\Subnets;
use App\Support\RowActions;
use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** One subnet: its settings, how full it is, the next free addresses, and the addresses recorded in it. */
#[Layout('layouts::tenant')]
class SubnetShow extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    public Subnet $subnet;

    private function canManage(): bool
    {
        return auth()->user()->can('network.manage');
    }

    public function addAddressAction(): Action
    {
        return Action::make('addAddress')->label('Add address')->modalWidth('2xl')
            ->visible(fn () => $this->canManage())
            ->schema(fn () => NetworkForms::address($this->subnet))
            ->fillForm(fn (array $arguments) => ['address' => $arguments['address'] ?? $this->subnet->nextFree(1)[0] ?? null, 'kind' => 'static'])
            ->action(function (array $data) {
                $ip = app(Subnets::class)->addAddress(auth()->user(), $this->subnet, $data);
                Notification::make()->title("{$ip->address} recorded")->success()->send();
            });
    }

    /** Adds a subnet inside this one, from one of the free blocks between its subnets. */
    public function addSubnetAction(): Action
    {
        return Action::make('addSubnet')->label('Add subnet inside')->color('gray')->modalWidth('2xl')
            ->visible(fn () => $this->canManage())
            ->schema(fn () => NetworkForms::subnet())
            ->fillForm(fn (array $arguments) => ['network' => $arguments['network'] ?? null, 'location_ids' => $this->subnet->effectiveLocations()->pluck('public_id')->all()])
            ->action(function (array $data) {
                $child = app(Subnets::class)->add(auth()->user(), $data, within: $this->subnet);
                Notification::make()->title("{$child->network} added")->success()->send();
            });
    }

    public function addRangeAction(): Action
    {
        return Action::make('addRange')->label('Add range')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->modalHeading('Add a named range')
            ->schema(fn () => $this->rangeFields())
            ->action(function (array $data) {
                $range = app(Subnets::class)->addRange(auth()->user(), $this->subnet, $data);
                Notification::make()->title($range->name.' added')->success()->send();
            });
    }

    public function editRangeAction(): Action
    {
        return Action::make('editRange')->label('Edit')->iconButton()->icon('heroicon-o-pencil-square')->size('sm')
            ->visible(fn () => $this->canManage())
            ->modalHeading(fn (array $arguments) => 'Edit '.($this->range($arguments)?->name ?? 'range'))
            ->schema(fn (array $arguments) => $this->rangeFields($this->range($arguments)))
            ->fillForm(fn (array $arguments) => $this->range($arguments)?->only(['name', 'start_address', 'end_address', 'note']) ?? [])
            ->extraModalFooterActions(fn (Action $action) => [
                Action::make('deleteRange')->visible(fn () => $this->canManage())->label('Delete')->color('danger')->requiresConfirmation()
                    ->modalDescription('Only the name goes; the addresses recorded in it stay.')
                    ->action(function () use ($action) {
                        if ($range = $this->range($action->getArguments())) {
                            app(Subnets::class)->deleteRange(auth()->user(), $range);
                        }
                        $action->cancelParentActions();
                    }),
            ])
            ->action(fn (array $data, array $arguments) => app(Subnets::class)->saveRange(auth()->user(), $this->range($arguments) ?? abort(404), $data));
    }

    private function range(array $arguments): ?IpRange
    {
        return $this->subnet->ranges()->where('public_id', $arguments['range'] ?? '')->first();
    }

    /** @return list<\Filament\Schemas\Components\Component> */
    private function rangeFields(?IpRange $editing = null): array
    {
        $cidr = $this->subnet->cidr();
        $inside = fn (string $what) => function (string $attribute, mixed $value, Closure $fail) use ($cidr, $what) {
            if (Cidr::pack((string) $value) === null) {
                $fail("Enter the {$what} as an address, such as ".inet_ntop($cidr->firstHost()).'.');
            } elseif (! $cidr->contains((string) $value)) {
                $fail("The {$what} has to be inside {$cidr}.");
            }
        };

        return [
            TextInput::make('name')->required()->maxLength(120)->placeholder('Printers'),
            Grid::make(2)->schema([
                TextInput::make('start_address')->label('From')->required()->maxLength(45)->rule(fn () => $inside('start')),
                TextInput::make('end_address')->label('To')->required()->maxLength(45)->rule(fn () => $inside('end'))
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get, $editing) {
                        $start = Cidr::pack((string) $get('start_address'));
                        $end = Cidr::pack((string) $value);
                        if ($start === null || $end === null) {
                            return;
                        }
                        if (strlen($start) !== strlen($end) || $end < $start) {
                            $fail('The range has to end after it starts.');

                            return;
                        }
                        $other = $this->subnet->ranges()->whereKeyNot($editing?->getKey() ?? 0)
                            ->where('start_packed', '<=', $end)->where('end_packed', '>=', $start)->first();
                        if ($other) {
                            $fail("It overlaps {$other->name} ({$other->start_address} to {$other->end_address}).");
                        }
                    }),
            ]),
            TextInput::make('note')->maxLength(255),
        ];
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')->modalWidth('2xl')
            ->visible(fn () => $this->canManage())
            ->schema(fn () => NetworkForms::subnet($this->subnet))
            ->fillForm(fn () => [...$this->subnet->only(['network', 'name', 'vlan_id', 'gateway', 'dns_servers', 'dhcp_start', 'dhcp_end', 'description']),
                'location_ids' => NetworkForms::locationsFill($this->subnet)])
            ->action(function (array $data) {
                app(Subnets::class)->save(auth()->user(), $this->subnet, $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->color('danger')->outlined()
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Delete '.$this->subnet->network.'?')
            ->modalDescription(fn () => trans_choice('{0} Nothing is recorded in it.|{1} Its one recorded address goes with it.|[2,*] Its :count recorded addresses go with it.', $this->subnet->addresses()->count()).' The activity log keeps the history.')
            ->modalSubmitActionLabel('Delete')
            ->action(function () {
                app(Subnets::class)->delete(auth()->user(), $this->subnet);
                Notification::make()->title('Subnet deleted')->success()->send();
                $this->redirectRoute('network.subnets');
            });
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->subnet->addresses()->getQuery()->with(['asset', 'virtualMachine']))
            ->defaultSort('packed')
            ->paginated([50, 100, 'all'])
            ->columns([
                TextColumn::make('address')->searchable(['address', 'hostname', 'holder', 'note'])->weight('medium')->fontFamily('mono')
                    ->sortable(query: fn ($query, string $direction) => $query->orderBy('packed', $direction)),
                TextColumn::make('kind')->badge()->formatStateUsing(fn (IpAddress $ip) => $ip->kindLabel())
                    ->color(fn (string $state) => match ($state) {
                        'reserved' => 'warning', 'dhcp' => 'info', default => 'gray'
                    }),
                TextColumn::make('holder')->label('Held by')->placeholder('Nothing recorded')
                    ->state(fn (IpAddress $ip) => match (true) {
                        $ip->asset !== null => trim(implode(' ', array_filter([$ip->asset->asset_tag, $ip->asset->name ?: $ip->asset->model]))),
                        $ip->virtualMachine !== null => $ip->virtualMachine->name,
                        default => $ip->holder,
                    })
                    ->description(fn (IpAddress $ip) => $ip->asset === null && $ip->virtualMachine ? 'Virtual machine' : null)
                    ->url(fn (IpAddress $ip) => match (true) {
                        $ip->asset !== null => auth()->user()->can('assets.view') ? route('assets.show', $ip->asset) : null,
                        $ip->virtualMachine !== null => route('network.vms.show', $ip->virtualMachine),
                        default => null,
                    }),
                TextColumn::make('hostname')->placeholder(''),
                TextColumn::make('note')->placeholder('')->wrap(),
            ])
            ->recordActions(RowActions::icons([
                Action::make('editAddress')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('2xl')->visible(fn () => $this->canManage())
                    ->schema(fn (IpAddress $ip) => NetworkForms::address($this->subnet, $ip))
                    ->fillForm(fn (IpAddress $ip) => $ip->only(['address', 'kind', 'asset_id', 'virtual_machine_id', 'holder', 'hostname', 'note']))
                    ->action(fn (IpAddress $ip, array $data) => app(Subnets::class)->saveAddress(auth()->user(), $ip, $data)),
                Action::make('deleteAddress')->label('Delete')->icon('heroicon-o-trash')->color('danger')->visible(fn () => $this->canManage())
                    ->requiresConfirmation()
                    ->modalHeading(fn (IpAddress $ip) => 'Delete '.$ip->address.'?')
                    ->modalDescription('It becomes free in this subnet. The activity log keeps its history.')
                    ->modalSubmitActionLabel('Delete')
                    ->action(fn (IpAddress $ip) => app(Subnets::class)->deleteAddress(auth()->user(), $ip)),
            ]))
            ->emptyStateHeading('No addresses recorded')
            ->emptyStateDescription('Record the static addresses, reservations and DHCP reservations in this subnet.');
    }

    public function render(): View
    {
        $this->subnet->load(['locations', 'vlan.locations', 'circuit.vendor'])->loadCount('addresses');

        return view('livewire.network.subnet-show', [
            'fill' => $this->subnet->fillLine(),
            'percent' => $this->subnet->percentFull(),
            'free' => $this->subnet->nextFree(5),
            'parent' => $this->subnet->parent(),
            'children' => $children = $this->subnet->children(),
            'freeBlocks' => $children->isEmpty() ? [] : $this->subnet->freeBlocks(),
            'ranges' => $this->subnet->ranges()->get(),
        ])->title($this->subnet->network.' '.$this->subnet->name);
    }
}
