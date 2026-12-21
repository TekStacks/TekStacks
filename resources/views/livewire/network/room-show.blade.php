<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('locations.show', $room->location) }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">{{ $room->location->name }}</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $room->name }}</h1>
            @if ($room->floor)<p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Floor {{ $room->floor }}</p>@endif
        </div>
        <div class="flex items-center gap-2">
            {{ $this->addRackAction }}
            {{ $this->editAction }}
            {{ $this->deleteAction }}
        </div>
    </div>
    @if ($room->notes)<section class="rounded-xl bg-white p-6 text-sm whitespace-pre-line shadow-xs dark:bg-gray-800">{{ $room->notes }}</section>@endif

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Racks</h2>
        @if ($room->racks->isEmpty())
            <p class="mt-2 text-sm text-gray-500">No racks in this room. Add one, then place equipment at {{ $room->location->name }} in it.</p>
        @else
            <div class="mt-4 flex flex-wrap items-start gap-6">
                @foreach ($room->racks as $rack)
                    <div class="w-72">
                        <a href="{{ route('network.racks.show', $rack) }}" class="text-sm font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $rack->name }}</a>
                        <div class="text-xs text-gray-500">{{ $rack->typeLabel() }} · {{ $rack->height_u }}U · {{ $rack->usedUnits() }}U used</div>
                        <x-network.rack-elevation :rack="$rack" :rows="$rack->elevation()" class="mt-2" />
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Power</h2>
            {{ $this->addCircuitAction }}
        </div>
        @if ($power === [])
            <p class="mt-2 text-sm text-gray-500">No power circuits recorded. Optional: add the power circuits here, then on each UPS, PDU or other piece of equipment record what feeds it, from its Network section.</p>
        @else
            @foreach ($power as $entry)
                @php($over = $entry['capacity'] && $entry['load'] > $entry['capacity'])
                <div class="mt-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="font-medium text-gray-800 dark:text-gray-100">{{ $entry['circuit']->name }}</span>
                            <span class="text-xs text-gray-500">{{ $entry['circuit']->summary() }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span @class(['text-xs', 'font-medium text-red-600' => $over, 'text-gray-500' => ! $over])>{{ $entry['load'] ? number_format($entry['load']).' W' : '' }}{{ $entry['capacity'] ? ' of '.number_format($entry['capacity']).' W usable' : '' }}</span>
                            {{ ($this->editCircuitAction)(['circuit' => $entry['circuit']->public_id]) }}
                            {{ ($this->deleteCircuitAction)(['circuit' => $entry['circuit']->public_id]) }}
                        </div>
                    </div>
                    @if ($entry['children'] === [])
                        <p class="mt-1 text-xs text-gray-500">Nothing recorded as fed from it.</p>
                    @else
                        <ul class="mt-1">
                            @foreach ($entry['children'] as $node)<x-network.power-node :node="$node" />@endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        @endif
    </section>

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Equipment in this room</h2>
        @if ($equipment->isEmpty())
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">None yet. Choose this room on a piece of equipment, under its location.</p>
        @else
            <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($equipment as $asset)
                    <li class="flex justify-between gap-2 py-1.5"><a href="{{ route('assets.show', $asset) }}" class="truncate hover:underline">{{ $asset->networkName() }}</a><span class="shrink-0 text-gray-500">{{ $asset->type?->name }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($circuits->isNotEmpty())
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Network circuits at {{ $room->location->name }}</h2>
            <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($circuits as $circuit)
                    <li class="flex justify-between gap-2 py-1.5"><a href="{{ route('network.circuits.show', $circuit) }}" class="hover:underline">{{ $circuit->label() }}</a><span class="text-gray-500">{{ $circuit->speed }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
    <x-filament-actions::modals />
</div>
