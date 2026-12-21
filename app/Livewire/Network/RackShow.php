<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Files\RecordPhotos;
use App\Livewire\Concerns\TakesRecordPhotos;
use App\Livewire\Concerns\UsesPhoneHandOff;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\File;
use App\Models\PhoneHandOff;
use App\Models\Rack;
use App\Models\RackItem;
use App\Network\RackPlacement;
use App\Network\RackPower;
use App\Network\Racks;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\Slider\Enums\PipsMode;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\RawJs;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** One rack drawn front and rear, top U first, from the equipment and rack items placed in it. */
#[Layout('layouts::tenant')]
class RackShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use TakesRecordPhotos;
    use UsesPhoneHandOff;

    public Rack $rack;

    protected function photoSubject(): Rack
    {
        return $this->rack;
    }

    protected function photoName(): string
    {
        return $this->rack->name;
    }

    /** Photos taken on a phone, through a QR code, land here while the modal is open. */
    public function phonePhotosAction(): Action
    {
        return $this->handOffAction('phonePhotos', PhoneHandOff::PHOTOS, $this->rack)->link()->size('sm')
            ->visible(fn () => $this->canAddPhotos());
    }

    /** Takes a photo off this rack. The file stays in Files. */
    public function removePhotoAction(): Action
    {
        return Action::make('removePhoto')->iconButton()->icon('heroicon-m-x-mark')->color('gray')->size('sm')->tooltip('Remove from rack')
            ->visible(fn () => $this->canAddPhotos())
            ->requiresConfirmation()->modalHeading('Take this photo off the rack?')->modalDescription('It stays in Files.')
            ->action(function (array $arguments, RecordPhotos $photos) {
                $photos->detach(auth()->user(), $this->rack, File::where('public_id', $arguments['file'] ?? '')->firstOrFail());
                Notification::make()->title('Photo removed from the rack')->body('It is still in Files.')->success()->send();
            });
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->schema(RackIndex::fields())
            ->fillForm(fn () => $this->rack->only(['name', 'type', 'location_id', 'room_id', 'height_u', 'usable_u', 'numbering', 'depth_in', 'notes']))
            ->action(fn (array $data) => app(Racks::class)->save(auth()->user(), $this->rack, $data));
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->color('danger')->outlined()
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->requiresConfirmation()->modalHeading(fn () => 'Delete '.$this->rack->name.'?')
            ->modalDescription('The equipment in it stays; it is just no longer placed in a rack.')
            ->action(function () {
                app(Racks::class)->delete(auth()->user(), $this->rack);
                Notification::make()->title('Rack deleted')->success()->send();
                $this->redirectRoute('network.racks');
            });
    }

    /** Puts an unplaced piece of equipment from this rack's location into the rack, from this page. */
    public function placeAction(): Action
    {
        return Action::make('place')->label('Place')->size('sm')->color('gray')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->modalHeading(fn (array $arguments) => 'Place '.($this->unplaced()->firstWhere('public_id', $arguments['asset'] ?? '')?->networkName() ?? 'equipment').' in '.$this->rack->name)
            ->schema(RackPlacement::fields(equipment: true))
            ->fillForm(function (array $arguments) {
                $asset = $this->unplaced()->firstWhere('public_id', $arguments['asset'] ?? '');

                return ['rack_units' => $asset?->rack_units ?? 1, 'rack_depth' => $asset?->rack_depth, 'rack_face' => 'front', 'rack_role' => $asset?->rack_role,
                    'rack_side' => $asset?->network_role === 'pdu' && ! $asset->rack_units ? 'left' : null];
            })
            ->action(function (array $data, array $arguments, RackPlacement $placement) {
                $asset = $this->unplaced()->firstWhere('public_id', $arguments['asset'] ?? '') ?? abort(404);
                try {
                    $warning = $placement->fromForm(auth()->user(), $asset, $this->rack, $data);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['mountedActions.0.data.rack_u' => $e->errors()['rack_u'] ?? $e->getMessage()]);
                }
                Notification::make()->title('Placed')->body($warning)->{$warning ? 'warning' : 'success'}()->send();
            });
    }

    /** Changes the role of equipment in this rack, or hangs it on the other side rail; opened from a side rail or the role badge. */
    public function editPlacementAction(): Action
    {
        return Action::make('editPlacement')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->modalHeading(fn (array $arguments) => 'Move '.($this->inRack($arguments)?->networkName() ?? 'equipment'))
            ->schema(RackPlacement::fields(equipment: true))
            ->fillForm(fn (array $arguments) => $this->inRack($arguments)?->only(['rack_side', 'rack_u', 'rack_units', 'rack_depth', 'rack_face', 'rack_role']) ?? [])
            ->extraModalFooterActions(fn (Action $action) => [
                Action::make('takeOut')->visible(fn () => auth()->user()->can('network.manage'))->label('Take out of rack')->color('danger')->requiresConfirmation()
                    ->action(function (RackPlacement $placement) use ($action) {
                        $placement->remove(auth()->user(), $this->inRack($action->getArguments()) ?? abort(404));
                        Notification::make()->title('Taken out of '.$this->rack->name)->success()->send();
                        $action->cancelParentActions();
                    }),
            ])
            ->action(function (array $data, array $arguments, RackPlacement $placement) {
                $asset = $this->inRack($arguments) ?? abort(404);
                try {
                    $warning = $placement->fromForm(auth()->user(), $asset, $this->rack, $data);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['mountedActions.0.data.rack_u' => $e->errors()['rack_u'] ?? $e->getMessage()]);
                }
                Notification::make()->title('Saved')->body($warning)->{$warning ? 'warning' : 'success'}()->send();
            });
    }

    private function inRack(array $arguments): ?Asset
    {
        return $this->rack->assets()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('public_id', $arguments['asset'] ?? '')->first();
    }

    /** Drag and drop: puts equipment from the unplaced list, or equipment or a rack item already in this rack, at U $u on $face. */
    public function drop(string $id, int $u, RackPlacement $placement, string $face = 'front'): void
    {
        abort_unless(auth()->user()->can('network.manage'), 403);
        $face = $face === 'rear' ? 'rear' : 'front';
        $item = str_starts_with($id, RackItem::PUBLIC_ID_PREFIX.'_') ? $this->rack->items()->where('public_id', $id)->first() : null;
        $found = $item ?? $this->unplaced()->firstWhere('public_id', $id)
            ?? $this->rack->assets()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('public_id', $id)->first()
            ?? abort(404);

        try {
            $warning = $found instanceof RackItem
                ? $placement->placeItem(auth()->user(), $found, $this->rack, $u, (int) $found->rack_units, $found->rack_depth, $face)
                : $placement->place(auth()->user(), $found, $this->rack, $u, (int) ($found->rack_units ?: 1), $found->rack_depth, $face);
        } catch (ValidationException $e) {
            Notification::make()->title('Not placed')->body($e->errors()['rack_u'][0] ?? $e->getMessage())->danger()->send();

            return;
        }
        Notification::make()->title($found->networkName().' at '.$found->fresh()->rackPosition())->body($warning)->{$warning ? 'warning' : 'success'}()->send();
        $this->dispatch('rack-occupied', occupied: $this->occupied());
    }

    /** Dragged from the rack onto "Not in a rack yet": out of the rack, kept at its location. Shelves are removed from their own menu. */
    public function unrack(string $id, RackPlacement $placement): void
    {
        abort_unless(auth()->user()->can('network.manage'), 403);
        $asset = $this->rack->assets()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('public_id', $id)->first();
        if ($asset === null) {
            Notification::make()->title('Only equipment comes out this way')->body('Click a shelf or panel in the rack to remove it.')->warning()->send();

            return;
        }

        $placement->remove(auth()->user(), $asset);
        Notification::make()->title($asset->networkName().' taken out of '.$this->rack->name)->success()->send();
        $this->dispatch('rack-occupied', occupied: $this->occupied());
    }

    /** Clicked on an empty U: adds a 1U, full depth item of kind Other at U $u on $face, refined later in Edit. */
    public function quickAdd(int $u, string $face = 'front'): void
    {
        abort_unless(auth()->user()->can('network.manage'), 403);
        $face = $face === 'rear' ? 'rear' : 'front';

        try {
            $item = app(Racks::class)->addItem(auth()->user(), $this->rack, ['kind' => 'other', 'rack_u' => $u, 'rack_units' => 1, 'rack_depth' => 'full', 'rack_face' => $face]);
        } catch (ValidationException $e) {
            Notification::make()->title('Not placed')->body($e->errors()['rack_u'][0] ?? $e->getMessage())->danger()->send();

            return;
        }
        Notification::make()->title($item->networkName().' added at '.$item->rackPosition())->success()->send();
        $this->dispatch('rack-occupied', occupied: $this->occupied());
        $this->dispatch('rack-item-added', item: $item->public_id);
    }

    /** Adds a shelf, blanking panel, cable manager or other item that is not equipment. */
    public function addItemAction(): Action
    {
        return Action::make('addItem')->label('Add shelf or panel')->color('gray')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->modalHeading('Add to '.$this->rack->name)
            ->schema(self::itemFields())
            ->fillForm(['kind' => 'shelf', 'rack_units' => 1, 'rack_face' => 'front'])
            ->action(function (array $data) {
                $item = $this->placed(fn () => app(Racks::class)->addItem(auth()->user(), $this->rack, $data));
                Notification::make()->title($item->networkName().' added at '.$item->rackPosition())->success()->send();
            });
    }

    /** Edits or removes a rack item; opened by clicking it in the rack. */
    public function editItemAction(): Action
    {
        return Action::make('editItem')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->modalHeading(fn (array $arguments) => 'Edit '.($this->item($arguments)?->networkName() ?? 'item'))
            ->schema(fn (array $arguments) => self::itemFields($this->room($this->item($arguments))))
            ->fillForm(fn (array $arguments) => $this->item($arguments)?->only(['kind', 'label', 'rack_u', 'rack_units', 'rack_depth', 'rack_face', 'notes']) ?? [])
            ->extraModalFooterActions(fn (Action $action) => [
                Action::make('removeItem')->visible(fn () => auth()->user()->can('network.manage'))->label('Remove from rack')->color('danger')->requiresConfirmation()
                    ->modalDescription('Equipment on a shelf stays in the rack\'s location, no longer in the rack.')
                    ->action(function () use ($action) {
                        app(Racks::class)->removeItem(auth()->user(), $this->item($action->getArguments()) ?? abort(404));
                        Notification::make()->title('Removed')->success()->send();
                        $action->cancelParentActions();
                    }),
            ])
            ->action(function (array $data, array $arguments) {
                $item = $this->item($arguments) ?? abort(404);
                $this->placed(fn () => app(Racks::class)->saveItem(auth()->user(), $item, $data));
                Notification::make()->title('Saved')->success()->send();
            });
    }

    /** Puts equipment that is not rack mount (a modem, a NAS, a small desktop) on a shelf. */
    public function shelveAction(): Action
    {
        return Action::make('shelve')->label('Add equipment')->size('xs')->color('gray')->icon('heroicon-m-plus')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->modalHeading(fn (array $arguments) => 'Put equipment on the '.lcfirst($this->item($arguments)?->networkName() ?? 'shelf'))
            ->schema([
                Select::make('asset')->label('Equipment')->required()->searchable()
                    ->options(fn () => $this->shelvable()->mapWithKeys(fn (Asset $a) => [$a->public_id => $a->networkName()]))
                    ->helperText(fn () => $this->rack->location ? 'Equipment at '.$this->rack->location->name.' that is in no rack.' : 'Give the rack a location first.'),
            ])
            ->action(function (array $data, array $arguments, RackPlacement $placement) {
                $shelf = $this->item($arguments) ?? abort(404);
                $asset = $this->shelvable()->firstWhere('public_id', $data['asset']) ?? abort(404);
                $placement->shelve(auth()->user(), $asset, $shelf);
                Notification::make()->title($asset->networkName().' is on the '.lcfirst($shelf->networkName()))->success()->send();
            });
    }

    /** Runs a rack item write, with its errors shown on the form's fields. */
    private function placed(callable $write): RackItem
    {
        try {
            return $write();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($messages, $field) => ['mountedActions.0.data.'.$field => $messages])->all());
        }
    }

    private function item(array $arguments): ?RackItem
    {
        return $this->rack->items()->with('assets')->where('public_id', $arguments['item'] ?? '')->first();
    }

    /**
     * The rack item form. Given $room, which reads the lowest U and returns the most U the item can fill from it,
     * Edit leads with a Height slider up to that, disabled when there is no room to grow.
     *
     * @param  (Closure(Get): int)|null  $room
     * @return list<\Filament\Schemas\Components\Component>
     */
    private static function itemFields(?Closure $room = null): array
    {
        $placement = RackPlacement::fields(height: $room === null);
        if ($room) {
            collect($placement)->first(fn ($field) => $field instanceof TextInput && $field->getName() === 'rack_u')?->live(onBlur: true);
        }

        return [
            Grid::make(2)->schema([
                // Keyed by the room, so the slider is drawn again when the lowest U changes its range.
                $room ? Group::make([
                    Slider::make('rack_units')->label('Height')->minValue(1)->maxValue(fn (Get $get) => $room($get))->step(1)->decimalPlaces(0)
                        ->disabled(fn (Get $get) => $room($get) === 1)
                        ->tooltips(RawJs::make('`${Math.round($value)} U`'))
                        ->pips(fn (Get $get) => $room($get) > 1 ? PipsMode::Range : null)->pipsFormatter(RawJs::make('`${Math.round($value)} U`'))
                        ->helperText(fn (Get $get) => $room($get) === 1 ? 'The U above it is taken or past the top of the rack.' : 'Up to '.$room($get).' U from its lowest U, to the next item or the top of the rack.'),
                ])->key(fn (Get $get) => 'height-'.$room($get), isInheritable: false)->columnSpanFull() : null,
                Select::make('kind')->label('What it is')->options(RackItem::KINDS)->required()->selectablePlaceholder(false),
                TextInput::make('label')->maxLength(120)->placeholder('Modems, top of rack'),
                ...$placement,
            ]),
            Textarea::make('notes')->rows(2)->maxLength(2000),
        ];
    }

    /**
     * For Edit: the most U $item can fill from the lowest U in the form, worked out once per U in a request.
     *
     * @return Closure(Get): int
     */
    private function room(?RackItem $item): Closure
    {
        $rooms = [];

        return function (Get $get) use ($item, &$rooms): int {
            $u = (int) $get('rack_u');

            return $rooms[$u] ??= $item ? $this->rack->roomAt($item, $u) : 1;
        };
    }

    /**
     * Everything in the U positions with its face and depth, for the drag outline, which applies the same rule as
     * Rack::occupant(): a U is shared only by two half depth things on opposite faces of a 4-post or enclosed rack.
     *
     * @return list<array{id: string, u: int, units: int, face: string, depth: ?string}>
     */
    private function occupied(): array
    {
        return $this->rack->placed()->map(fn ($t) => ['id' => $t->public_id, 'u' => (int) $t->rack_u, 'units' => max(1, (int) $t->rack_units),
            'face' => Rack::faceOf($t), 'depth' => $t->rack_depth])->values()->all();
    }

    /** Equipment at the rack's location in no rack, of any type, for a shelf. @return Collection<int, Asset> */
    private function shelvable(): Collection
    {
        if (! $this->rack->location_id) {
            return collect();
        }

        return Asset::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('organization_id', $this->rack->organization_id)->where('location_id', $this->rack->location_id)
            ->whereNull('rack_id')->active()->orderBy('asset_tag')->limit(300)->get();
    }

    /** Types that go in a rack. "Other" covers anything else someone racked. */
    private const RACK_TYPES = ['server', 'network', 'switch', 'router', 'firewall', 'storage', 'ups', 'pdu', 'patch_panel', 'console_server', 'other'];

    /**
     * Equipment at this rack's location in no rack that could go in one: a rack mounted type, or anything with a rack
     * height recorded. Laptops, phones and desk monitors stay out. @return \Illuminate\Support\Collection<int, Asset>
     */
    private function unplaced(): Collection
    {
        if (! $this->rack->location_id) {
            return collect();
        }

        return Asset::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('organization_id', $this->rack->organization_id)->where('location_id', $this->rack->location_id)
            ->whereNull('rack_id')->active()
            ->where(fn ($q) => $q->whereNotNull('rack_units')->orWhereIn('asset_type_id', AssetType::whereIn('key', self::RACK_TYPES)->whereNull('tenant_id')->select('id')))
            ->with('manufacturer')->orderBy('asset_tag')->limit(100)->get();
    }

    public function render(): View
    {
        $this->rack->loadMissing(['location', 'room']);

        return view('livewire.network.rack-show', [
            'front' => $this->rack->elevation('front'),
            'verticals' => $this->rack->verticals(),
            'power' => RackPower::for($this->rack),
            'rear' => $this->rack->elevation('rear'),
            'unplaced' => $this->unplaced(),
            'occupied' => $this->occupied(),
            'canManage' => auth()->user()->can('network.manage'),
            'photos' => $this->canSeePhotos() ? app(RecordPhotos::class)->for($this->rack) : null,
            'canAddPhotos' => $this->canAddPhotos(),
        ])->title($this->rack->name);
    }
}
