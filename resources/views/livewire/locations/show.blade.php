@php($tel = fn (?string $phone) => $phone ? '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', $phone)).'" class="hover:underline">'.e($phone).'</a>' : null)
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            @can('catalog.manage')
                <a href="{{ route('configure.list', 'locations') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Locations</a>
            @endcan
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $location->name }}</h1>
            <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">
                {{ collect([
                    $employees ? trans_choice(':count person|:count people', $employees->count()) : null,
                    $equipment ? trans_choice(':count piece of equipment|:count pieces of equipment', $equipment->count()) : null,
                ])->filter()->join(' · ') }}
                @if ($location->archived_at) · <span class="rounded bg-gray-200 px-1.5 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-300">Archived</span>@endif
            </p>
        </div>
        <div class="flex items-center gap-2">{{ $this->archiveAction }}{{ $this->restoreAction }}{{ $this->editAction }}</div>
    </div>

    @if ($showImage)
        @php($picture = $location->image)
        <section class="overflow-hidden rounded-xl bg-white shadow-xs dark:bg-gray-800">
            @if ($picture && $adjustingImage && $canSetImage)
                @php([$focusX, $focusY] = $location->imageFocus())
                <div wire:key="image-focus-{{ $picture->public_id }}" x-data="imageFocus({ x: {{ $focusX }}, y: {{ $focusY }} })" x-init="$nextTick(() => $refs.frame.focus())">
                    <div x-ref="frame" tabindex="0" role="application" aria-label="Focus point of the image. Click the part that must stay in view, drag the image, or use the arrow keys."
                         class="relative h-56 w-full cursor-move touch-none select-none overflow-hidden focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-inset sm:h-72"
                         x-on:pointerdown.prevent="down($event)" x-on:pointermove="move($event)" x-on:pointerup="up($event)" x-on:pointercancel="drag = null"
                         x-on:keydown.left.prevent="nudge(-2, 0)" x-on:keydown.right.prevent="nudge(2, 0)" x-on:keydown.up.prevent="nudge(0, -2)" x-on:keydown.down.prevent="nudge(0, 2)">
                        <img x-ref="image" src="{{ route('files.image', $picture) }}" alt="{{ $location->name }}" draggable="false"
                             class="pointer-events-none h-full w-full object-cover" style="object-position: {{ $focusX }}% {{ $focusY }}%" x-bind:style="{ objectPosition: position }">
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-6 py-3 dark:border-gray-700/60">
                        <p class="text-sm text-gray-600 dark:text-gray-400">Click the part that must stay in view, drag the image, or use the arrow keys.</p>
                        <div class="flex items-center gap-2">
                            <x-filament::button color="gray" size="sm" wire:click="cancelImageFocus">Cancel</x-filament::button>
                            <x-filament::button size="sm" x-on:click="$wire.saveImageFocus(x, y)" wire:loading.attr="disabled" wire:target="saveImageFocus">Save focus</x-filament::button>
                        </div>
                    </div>
                    @if ($errors->has('x') || $errors->has('y'))
                        <p class="px-6 pt-3 text-sm text-red-600">{{ $errors->first('x') ?: $errors->first('y') }}</p>
                    @endif
                </div>
            @elseif ($picture)
                <a href="{{ route('files.image', $picture) }}" target="_blank" title="{{ $picture->name }}" class="block">
                    <img src="{{ route('files.image', $picture) }}" alt="{{ $location->name }}" class="h-56 w-full object-cover sm:h-72"
                         @if ($location->image_focus_x !== null) style="object-position: {{ $location->imageFocus()[0] }}% {{ $location->imageFocus()[1] }}%" @endif>
                </a>
            @endif
            @if ($canSetImage)
                <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-3">
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        {{ $picture ? 'A new image replaces this one.' : 'No image yet. A photo of the front of the building helps someone find it. Location and camera details are removed when it is saved.' }}
                    </p>
                    <div class="flex items-center gap-4">
                        <span class="camera:hidden">{{ $this->phoneImageAction }}</span>
                        <label class="cursor-pointer text-sm font-medium text-blue-600 hover:underline camera:hidden dark:text-blue-400">
                            <span wire:loading.remove wire:target="image">Upload</span>
                            <span wire:loading wire:target="image">Saving</span>
                            <input type="file" wire:model="image" accept="image/*" class="sr-only">
                        </label>
                        <label class="hidden cursor-pointer text-sm font-medium text-blue-600 hover:underline camera:inline dark:text-blue-400">
                            <span wire:loading.remove wire:target="image">Take photo</span>
                            <span wire:loading wire:target="image">Saving</span>
                            <input type="file" wire:model="image" accept="image/*" capture="environment" class="sr-only">
                        </label>
                        <span x-data x-on:location-image-focus-closed.window="setTimeout(() => $el.querySelector('button')?.focus())">{{ $this->adjustImageAction }}</span>
                        {{ $this->removeImageAction }}
                    </div>
                </div>
                @error('image')<p class="px-6 pb-3 text-sm text-red-600">{{ $message }}</p>@enderror
            @endif
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <x-heading :level="2" title="Address" flush />
            @if ($lines = $location->addressLines())
                <address class="mt-3 text-sm not-italic text-gray-800 dark:text-gray-100">
                    @foreach ($lines as $line)<span class="block">{{ $line }}</span>@endforeach
                </address>
                @if ($mapUrl = $location->mapUrl())
                    <a href="{{ $mapUrl }}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-block text-sm text-blue-600 hover:underline dark:text-blue-400">Open in a map</a>
                @endif
            @else
                <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">Not recorded</p>
            @endif
            @if ($phones = $location->numberedPhones())
                <dl class="mt-4 space-y-2 text-sm">
                    @foreach ($phones as $entry)
                        @php($isFax = ($entry['kind'] ?? 'phone') === 'fax')
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ \App\Models\Location::phoneCaption($entry) }}</dt>
                            @if ($isFax)<dd class="text-gray-800 dark:text-gray-100">{{ $entry['number'] }}</dd>@else<dd class="text-gray-800 dark:text-gray-100">{!! $tel($entry['number']) !!}</dd>@endif
                        </div>
                    @endforeach
                </dl>
            @endif
        </section>

        @foreach ($employeeFields as $named)
            <x-employees.contact-card :label="$named['label']" :employee="$named['employee']" />
        @endforeach

        @if ($custom !== [] || filled($location->notes))
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <x-heading :level="2" title="Details" flush />
                @if ($custom !== [])
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach ($custom as $row)
                            <div><dt class="text-xs text-gray-500 dark:text-gray-400">{{ $row['label'] }}</dt><dd class="whitespace-pre-line text-gray-800 dark:text-gray-100">{{ $row['value'] }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                @if (filled($location->notes))
                    <p class="mt-3 whitespace-pre-line text-sm text-gray-800 dark:text-gray-100">{{ $location->notes }}</p>
                @endif
            </section>
        @endif
    </div>

    <x-docs.mentioned-in :names="[$location->name]" />
    <x-changes.touching :subject="$location" />
    <x-links.on-record :subject="$location" />

    @if ($network !== null)
        @php($filter = ['filters' => ['location_id' => ['value' => $location->public_id]]])
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800" x-data="{ copied: false }">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-heading :level="2" title="Network" flush />
                <p class="flex flex-wrap gap-4 text-sm">
                    <a href="{{ route('network.subnets', $filter) }}" class="hover:underline">{{ trans_choice(':count subnet|:count subnets', $network['subnets']->count()) }}</a>
                    <a href="{{ route('network.vlans', $filter) }}" class="hover:underline">{{ trans_choice(':count VLAN|:count VLANs', $network['vlans']->count()) }}</a>
                    <a href="{{ route('network.circuits', ['filters' => ['location' => ['value' => $location->public_id]]]) }}" class="hover:underline">{{ trans_choice(':count circuit|:count circuits', $network['circuits']->count()) }}</a>
                    <a href="{{ route('network.racks', $filter) }}" class="hover:underline">{{ trans_choice(':count rack|:count racks', $network['racks']) }}</a>
                </p>
            </div>
            <div class="mt-4">
                <x-heading :level="3" title="Circuits" flush />
                @if ($network['circuits']->isEmpty())
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">None with an end here.</p>
                @else
                    @php($connections = $network['connections'])
                    <div class="mt-3 grid gap-6 md:grid-cols-2">
                        @if ($connections['connected'] !== [])
                            <div class="min-w-0">
                                <x-heading :level="4" title="Connected locations" flush />
                                <div class="mt-1 space-y-3">
                                    @foreach ($connections['connected'] as $group)
                                        <div wire:key="connected-{{ $group['location']->public_id }}">
                                            <p class="text-sm break-words"><a href="{{ route('locations.show', $group['location']) }}" class="font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $group['location']->name }}</a></p>
                                            <x-network.location-circuits :circuits="$group['circuits']" class="border-l border-gray-200 pl-3 dark:border-gray-700/60" />
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        @if ($connections['networks'] !== [])
                            <div class="min-w-0">
                                <x-heading :level="4" title="Private networks" flush />
                                <div class="mt-1 space-y-3">
                                    @foreach ($connections['networks'] as $group)
                                        <div wire:key="network-{{ $group['network']->public_id }}">
                                            <p class="text-sm break-words"><a href="{{ route('network.private-networks', ['tableSearch' => $group['network']->name]) }}" class="font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $group['network']->name }}</a></p>
                                            <div class="border-l border-gray-200 pl-3 dark:border-gray-700/60">
                                                <x-network.location-circuits :circuits="$group['circuits']" />
                                                @if ($group['others'] === [])
                                                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">No other location is on it yet.</p>
                                                @else
                                                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Also on it</p>
                                                    <x-network.location-names :locations="$group['others']" />
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        @if ($connections['internet'] !== [] || $connections['through'] !== [] || $connections['serves'] !== [])
                            <div class="min-w-0">
                                <x-heading :level="4" title="Internet" flush />
                                @if ($connections['internet'] !== [])
                                    <x-network.location-circuits :circuits="$connections['internet']" />
                                @endif
                                @foreach (['through' => 'Goes online through', 'serves' => 'Online through this location'] as $list => $lead)
                                    @if ($connections[$list] !== [])
                                        @php($first = $connections['internet'] === [] && ($list === 'through' || $connections['through'] === []))
                                        <p @class(['text-sm text-gray-500 dark:text-gray-400', 'mt-1' => $first, 'mt-3' => ! $first])>{{ $lead }}</p>
                                        <x-network.location-names :locations="$connections[$list]" />
                                    @endif
                                @endforeach
                            </div>
                        @endif
                        @foreach (['open' => 'No other location recorded', 'disconnected' => 'Disconnected'] as $list => $heading)
                            @if ($connections[$list] !== [])
                                <div class="min-w-0">
                                    <x-heading :level="4" :title="$heading" flush />
                                    <x-network.location-circuits :circuits="$connections[$list]" />
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="mt-6 grid gap-6 md:grid-cols-2">
                <div>
                    <x-heading :level="3" title="Subnets" flush />
                    @if ($network['subnets']->isEmpty())
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">None recorded here.</p>
                    @else
                        <ul class="mt-1 space-y-1 text-sm">
                            @foreach ($network['subnets'] as $subnet)
                                <li class="flex flex-wrap items-baseline justify-between gap-2">
                                    <a href="{{ route('network.subnets.show', $subnet) }}" class="hover:underline"><span class="font-mono">{{ $subnet->network }}</span> {{ $subnet->name }}</a>
                                    <span class="text-gray-500 dark:text-gray-400">{{ $subnet->circuit ? 'IP block of '.$subnet->circuit->label() : ($subnet->gateway ? 'Gateway '.$subnet->gateway : '') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                <div>
                    <x-heading :level="3" title="VLANs" flush />
                    @if ($network['vlans']->isEmpty())
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">None recorded here.</p>
                    @else
                        <ul class="mt-1 space-y-1 text-sm">
                            @foreach ($network['vlans'] as $vlan)
                                @php($elsewhere = $vlan->locations->reject(fn ($other) => $other->is($location)))
                                <li class="flex flex-wrap items-baseline justify-between gap-2">
                                    <a href="{{ route('network.vlans', $filter) }}" class="hover:underline">{{ $vlan->label() }}</a>
                                    <span class="text-gray-500 dark:text-gray-400">{{ $vlan->locations->isEmpty() ? 'Every location' : ($elsewhere->isEmpty() ? '' : 'Also at '.\App\Network\Placement::names($elsewhere)) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
            <div class="mt-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <x-heading :level="3" title="Rooms and racks" flush />
                    {{ $this->addRoomAction }}
                </div>
                @if ($network['rooms']->isEmpty() && $network['loose']->isEmpty())
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">None recorded. Add a room, such as a server room or closet, or add racks straight to this location under Infrastructure, Racks. Both are optional.</p>
                @else
                    <ul class="mt-1 space-y-1 text-sm">
                        @foreach ($network['rooms'] as $room)
                            <li><a href="{{ route('network.rooms.show', $room) }}" class="font-medium hover:underline">{{ $room->name }}</a> <span class="text-gray-500 dark:text-gray-400">{{ trans_choice(':count rack|:count racks', $room->racks_count) }}</span></li>
                        @endforeach
                        @foreach ($network['loose'] as $rack)
                            <li><a href="{{ route('network.racks.show', $rack) }}" class="hover:underline">{{ $rack->name }}</a> <span class="text-gray-500 dark:text-gray-400">rack, no room</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @if ($network['diagram'])
                <div wire:ignore class="mt-4 overflow-x-auto">
                    <pre class="mermaid">{{ $network['diagram'] }}</pre>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400">
                    <span>Drawn from the records each time: circuits here and where they go, network equipment here, and their connections.</span>
                    <x-filament::button size="xs" color="gray" x-on:click="navigator.clipboard.writeText($refs.source.value); copied = true; setTimeout(() => copied = false, 1500)">
                        <span x-show="! copied">Copy as Mermaid</span><span x-show="copied" x-cloak>Copied</span>
                    </x-filament::button>
                </div>
                <textarea x-ref="source" class="hidden" readonly>{{ $network['diagram'] }}</textarea>
            @else
                <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">Nothing to draw yet. Put network equipment such as a switch or firewall here, or add a circuit with an end here.</p>
            @endif
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        @if ($employees !== null)
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <x-heading :level="2" title="People" flush />
                @if ($employees->isEmpty())
                    <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Nobody works here yet.</p>
                @else
                    <ul class="mt-4 divide-y divide-gray-100 dark:divide-gray-700/60">
                        @foreach ($employees as $employee)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2 text-sm">
                                <a href="{{ route('employees.show', $employee) }}" class="font-medium hover:underline">{{ $employee->name }}</a>
                                <span class="text-gray-600 dark:text-gray-400">{{ collect([$employee->job_title, $employee->department?->name])->filter()->join(', ') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @if ($equipment !== null)
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <x-heading :level="2" title="Equipment" flush />
                @if ($equipment->isEmpty())
                    <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">No equipment kept here.</p>
                @else
                    <ul class="mt-4 divide-y divide-gray-100 dark:divide-gray-700/60">
                        @foreach ($equipment as $asset)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2 text-sm">
                                <a href="{{ route('assets.show', $asset) }}" class="font-medium hover:underline">
                                    {{ trim(($asset->manufacturer?->name ?? '').' '.($asset->model ?? '')) ?: ($asset->type?->name ?? 'Equipment') }}
                                    @if ($asset->asset_tag)<span class="ml-1 font-normal text-gray-500 dark:text-gray-400">{{ $asset->asset_tag }}</span>@endif
                                </a>
                                <span class="text-gray-600 dark:text-gray-400">{{ $asset->currentCustody?->holderName() ?? 'Unassigned' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif
    </div>
    <x-filament-actions::modals />
</div>
