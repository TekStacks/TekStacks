<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('network.racks') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Racks</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $rack->name }}</h1>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                {{ $rack->typeLabel() }} · {{ $rack->height_u }}U{{ $rack->topUsable() < $rack->height_u ? ', '.$rack->topUsable().'U usable' : '' }} · {{ $rack->usedUnits() }}U in use
                @if ($rack->depth_in) · {{ $rack->depth_in }} in deep @endif
                @if ($rack->room) · <a href="{{ route('network.rooms.show', $rack->room) }}" class="underline">{{ $rack->room->name }}</a>@endif
                @if ($rack->location) · <a href="{{ route('locations.show', $rack->location) }}" class="underline">{{ $rack->location->name }}</a>@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button tag="a" color="gray" icon="heroicon-o-device-phone-mobile" href="{{ route('network.racks.walkthrough', $rack) }}">Walk through</x-filament::button>
            <x-filament::button tag="a" color="gray" icon="heroicon-o-document-arrow-down" href="{{ route('network.racks.export', ['rack' => $rack, 'format' => 'pdf']) }}" target="_blank">PDF</x-filament::button>
            <x-filament::button tag="a" color="gray" icon="heroicon-o-table-cells" href="{{ route('network.racks.export', ['rack' => $rack, 'format' => 'csv']) }}">Spreadsheet</x-filament::button>
            {{ $this->editAction }}
            {{ $this->deleteAction }}
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3" x-data="rackDrop({ height: {{ $rack->height_u }}, usable: {{ $rack->topUsable() }}, occupied: @js($occupied), twoPost: @js($rack->type === 'two_post') })" @rack-occupied.window="occupied = $event.detail.occupied"
        @rack-item-added.window="focusItem($event.detail.item)">
        <section class="min-w-0 rounded-xl bg-white p-4 shadow-xs sm:p-6 dark:bg-gray-800 lg:col-span-2">
            <div class="grid gap-6 sm:grid-cols-2">
                @foreach (['front' => $front, 'rear' => $rear] as $face => $rows)
                    <div class="min-w-0">
                        <x-network.rack-elevation :rack="$rack" :rows="$rows" :face="$face" :verticals="$verticals" :draggable="$canManage" class="mx-auto w-full max-w-xl" />
                    </div>
                @endforeach
            </div>
            @if ($canManage)
                <p class="mt-3 text-center text-xs text-gray-500">Drag equipment from the list, or anything in the rack, onto either face. Click an empty U to add an item there. Dimmed rows are full depth equipment mounted on the other side. Click a shelf or panel to edit it.</p>
                <div class="mt-3 flex justify-center">{{ $this->addItemAction }}</div>
            @endif
        </section>
        <div class="min-w-0 space-y-6">
            <section class="relative rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800"
                @if ($canManage) @dragover.prevent="overRemove()" @dragleave.self="removing = false" @drop.prevent="dropRemove()"
                    :class="removing ? 'outline-2 outline-red-500' : (fromRack() ? 'outline-2 outline-dashed outline-gray-300 dark:outline-gray-600' : '')" @endif>
                @if ($canManage)
                    <div x-show="fromRack()" x-cloak class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/90 text-sm font-medium dark:bg-gray-800/90"
                        :class="removing ? 'text-red-600 dark:text-red-400' : 'text-gray-600 dark:text-gray-300'">
                        <x-filament::icon icon="heroicon-o-arrow-down-tray" class="mr-2 h-5 w-5" />Drop here to take it out of the rack
                    </div>
                @endif
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Not in a rack yet</h2>
                @if (! $rack->location)
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Give this rack a location to see the equipment there that could go in it.</p>
                @elseif ($unplaced->isEmpty())
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Nothing rack mountable at {{ $rack->location->name }} is waiting. Servers, network gear, other equipment and anything with a rack height show here once their location is {{ $rack->location->name }}.</p>
                @else
                    <p class="mt-2 text-xs text-gray-500">Servers, network gear, other equipment and anything with a rack height at {{ $rack->location->name }}, in no rack. Click a name to open it, or Place to put it in this rack.</p>
                    <ul class="mt-2 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                        @foreach ($unplaced as $asset)
                            <li class="flex items-center justify-between gap-2 py-1.5" @if ($canManage) draggable="true" @dragstart="start($event, @js($asset->public_id), {{ max(1, (int) $asset->rack_units) }}, @js($asset->rack_depth))" @dragend="end()" @endif>
                                <span class="flex min-w-0 items-center gap-2">
                                    @if ($canManage)<x-filament::icon icon="heroicon-o-bars-2" class="h-4 w-4 shrink-0 cursor-grab text-gray-400" />@endif
                                    <a href="{{ route('assets.show', $asset) }}" class="truncate hover:underline">{{ $asset->networkName() }}</a>
                                    <span class="shrink-0 text-xs text-gray-500">{{ max(1, (int) $asset->rack_units) }}U</span>
                                </span>
                                {{ ($this->placeAction)(['asset' => $asset->public_id]) }}
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Power</h2>
                @if ($power['circuits']->isEmpty())
                    <p class="mt-2 text-sm text-gray-800 dark:text-gray-100">Draws {{ number_format($power['draw']) }} W.</p>
                    <p class="mt-1 text-xs text-gray-500">No power circuit feeds a PDU or UPS in this rack yet. Add a power feed from a power circuit on the PDU's page to see the budget.</p>
                @else
                    <p class="mt-2 text-sm text-gray-800 dark:text-gray-100">
                        Draws {{ number_format($power['draw']) }} W @if ($power['capacity'])of {{ number_format($power['capacity']) }} W{{ $power['redundant'] ? ' per side' : '' }} ({{ $power['percent'] }}%)@endif
                    </p>
                    @if ($power['percent'] !== null)
                        <div class="mt-2 h-2 rounded-full bg-gray-100 dark:bg-gray-700">
                            <div class="h-2 rounded-full {{ $power['percent'] >= 80 ? 'bg-red-500' : ($power['percent'] >= 60 ? 'bg-yellow-500' : 'bg-green-600') }}" style="width: {{ min(100, $power['percent']) }}%"></div>
                        </div>
                    @endif
                    @if ($power['redundant'])<p class="mt-1 text-xs text-gray-500">Fed from A and B: either side has to carry the whole rack, so the budget is the smaller side.</p>@endif
                    @if (($power['percent'] ?? 0) >= 80)<p class="mt-1 text-xs font-medium text-red-600 dark:text-red-400">Past 80% of the power circuits' safe load.</p>@endif
                    <ul class="mt-2 space-y-0.5 text-xs text-gray-600 dark:text-gray-400">
                        @foreach ($power['circuits'] as $c)
                            <li>@if ($c['side'])<span class="font-medium">{{ $c['side'] }}</span> @endif{{ collect([$c['circuit']->name, $c['circuit']->summary()])->filter()->join(', ') }}{{ $c['capacity'] ? ', '.number_format($c['capacity']).' W safe load' : ', capacity not recorded' }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($power['estimated'] > 0)<p class="mt-1 text-xs text-gray-500">{{ trans_choice('{1} One piece of equipment counts its typical draw from the device library.|[2,*] :count pieces of equipment count their typical draw from the device library.', $power['estimated']) }}</p>@endif
                @if ($power['unknown'] > 0)<p class="mt-1 text-xs text-gray-500">{{ trans_choice('{1} One piece of equipment has no draw recorded.|[2,*] :count pieces of equipment have no draw recorded.', $power['unknown']) }} Set it with Power on its page.</p>@endif
            </section>
            @if ($photos !== null)
                <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Photos</h2>
                        @if ($canAddPhotos)
                            <div class="flex items-center gap-4">
                                <span class="camera:hidden">{{ $this->phonePhotosAction }}</span>
                                <label class="cursor-pointer text-sm font-medium text-blue-600 hover:underline camera:hidden dark:text-blue-400">
                                    <span wire:loading.remove wire:target="photo">Upload</span>
                                    <span wire:loading wire:target="photo">Saving</span>
                                    <input type="file" wire:model="photo" accept="image/*" class="sr-only">
                                </label>
                                <label class="hidden cursor-pointer text-sm font-medium text-blue-600 hover:underline camera:inline dark:text-blue-400">
                                    <span wire:loading.remove wire:target="photo">Add photo</span>
                                    <span wire:loading wire:target="photo">Saving</span>
                                    <input type="file" wire:model="photo" accept="image/*" capture="environment" class="sr-only">
                                </label>
                            </div>
                        @endif
                    </div>
                    @error('photo')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    @if ($photos->isEmpty())
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">No photos yet. A photo of the front and rear shows what the drawing cannot: cabling, labels, what is on the floor. Location and camera details are removed when it is saved.</p>
                    @else
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            @foreach ($photos as $file)
                                <div class="group relative" wire:key="photo-{{ $file->public_id }}">
                                    <a href="{{ route('files.image', $file) }}" target="_blank" title="{{ $file->name }}">
                                        <img src="{{ route('files.image', ['file' => $file, 'thumb' => 1]) }}" alt="{{ $file->name }}" loading="lazy" class="aspect-square w-full rounded-lg object-cover">
                                    </a>
                                    @if ($canAddPhotos)
                                        <div class="absolute right-1 top-1 rounded-full bg-white/90 dark:bg-gray-900/90">{{ ($this->removePhotoAction)(['file' => $file->public_id]) }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">How it works</h2>
                <p class="mt-2 text-sm">Equipment comes from your equipment list: add it there with this rack's location, then place it from here or from its own page, in its Network section. Click anything in the rack to open it.</p>
                @if ($rack->notes)<p class="mt-3 whitespace-pre-line text-sm">{{ $rack->notes }}</p>@endif
            </section>
        </div>
    </div>
    <x-filament-actions::modals />
</div>
