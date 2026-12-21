<section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Network</h2>
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->setRoleAction }}
            {{ $this->placeInRackAction }}
            {{ $this->powerAction }}
            {{ $this->consoleAction }}
            {{ $this->connectAction }}
        </div>
    </div>

    <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        <div>
            <dt class="text-xs text-gray-500 dark:text-gray-400">Type</dt>
            <dd>{{ $asset->type?->name ?? 'None' }}</dd>
        </div>
        <div>
            <dt class="text-xs text-gray-500 dark:text-gray-400">Addresses</dt>
            <dd>
                @forelse ($addresses as $ip)
                    <a href="{{ route('network.subnets.show', $ip->subnet) }}" class="font-mono hover:underline">{{ $ip->address }}</a>@if ($ip->hostname) <span class="text-gray-500">{{ $ip->hostname }}</span>@endif<br>
                @empty
                    None recorded
                @endforelse
            </dd>
        </div>
        @if ($asset->rack)
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Rack</dt>
                <dd><a href="{{ route('network.racks.show', $asset->rack) }}" class="hover:underline">{{ $asset->rack->name }}</a>, {{ $asset->rackPosition() }}</dd>
            </div>
        @endif
        @if ($console)
            @php($server = $console->endOf($asset) === 'a' ? $console->zAsset : $console->aAsset)
            @php($serverEnd = $console->endOf($asset) === 'a' ? 'z' : 'a')
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">Console</dt>
                <dd><a href="{{ route('network.ports', $server) }}" class="hover:underline">{{ $server->networkName() }}</a>, port {{ $console->{$serverEnd.'_port_number'} ?? $console->{$serverEnd.'_port'} }}@if ($console->cable_label) <span class="text-gray-500">· label {{ $console->cable_label }}</span>@endif</dd>
            </div>
        @endif
        @if ($circuits->isNotEmpty())
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-500 dark:text-gray-400">Circuits landing here</dt>
                <dd>
                    @foreach ($circuits as $circuit)
                        <a href="{{ route('network.circuits.show', $circuit) }}" class="hover:underline">{{ $circuit->label() }}</a>@if ($circuit->speed) <span class="text-gray-500">{{ $circuit->speed }}</span>@endif<br>
                    @endforeach
                </dd>
            </div>
        @endif
        @if ($published->isNotEmpty())
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-500 dark:text-gray-400">Published to the internet</dt>
                <dd>
                    @foreach ($published as $service)
                        <span class="font-mono">{{ $service->external_address ?? 'No fixed address' }}</span> {{ $service->name }} <span class="text-gray-500">{{ $service->kindLabel() }}@if ($service->ports), {{ $service->ports }}@endif</span>
                        on <a href="{{ route('network.circuits.show', $service->circuit) }}" class="hover:underline">{{ $service->circuit->label() }}</a><br>
                    @endforeach
                </dd>
            </div>
        @endif
    </dl>

    @if ($panel && $panel['ports'] !== [])
        <div class="mt-5 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-xs text-gray-500 dark:text-gray-400">Ports</h3>
            <a href="{{ route('network.ports', $asset) }}" class="text-xs font-medium text-blue-600 hover:underline dark:text-blue-400">Open the port map</a>
        </div>
        <a href="{{ route('network.ports', $asset) }}" class="mt-2 block overflow-x-auto" title="Open the port map">
            <x-network.port-faceplate :layout="\App\Network\PortPanel::layout($asset, $panel['ports'])" compact />
        </a>
        <p class="mt-1 text-xs text-gray-500">{{ collect($panel['ports'])->whereNotNull('connection')->count() }} of {{ count($panel['ports']) }} ports connected.</p>
    @elseif (auth()->user()->can('network.manage'))
        <p class="mt-5 text-xs"><a href="{{ route('network.ports', $asset) }}" class="font-medium text-blue-600 hover:underline dark:text-blue-400">Map its ports</a> <span class="text-gray-500">for a switch, firewall, or a server's NICs.</span></p>
    @endif

    @if ($feeds->isNotEmpty() || $powers->isNotEmpty() || $asset->power_watts || auth()->user()->can('network.manage'))
        <div class="mt-5 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-xs text-gray-500 dark:text-gray-400">Power{{ $asset->power_watts ? ', draws '.number_format($asset->power_watts).' W' : '' }}{{ $asset->power_capacity_w ? ', supplies up to '.number_format($asset->power_capacity_w).' W' : '' }}</h3>
            {{ $this->addFeedAction }}
        </div>
        @if ($feeds->isEmpty())
            <p class="mt-1 text-xs text-gray-500">No power feed recorded.</p>
        @else
            <ul class="mt-1 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($feeds as $feed)
                    <li class="flex items-center justify-between gap-2 py-1.5" wire:key="feed-{{ $feed->public_id }}">
                        <span>@if ($feed->source)<a href="{{ route('assets.show', $feed->source) }}" class="hover:underline">{{ $feed->sourceName() }}</a>@else{{ $feed->sourceName() }}@endif</span>
                        {{ ($this->removeFeedAction)(['feed' => $feed->public_id]) }}
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($powers->isNotEmpty())
            <p class="mt-2 text-xs text-gray-500">Powers: {{ $powers->map(fn ($f) => $f->asset?->networkName().($f->outlet ? ' (outlet '.$f->outlet.')' : ''))->join(', ') }}</p>
        @endif
    @endif

    @if ($connections->isNotEmpty())
        <h3 class="mt-5 text-xs text-gray-500 dark:text-gray-400">Connections</h3>
        <ul class="mt-1 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
            @foreach ($connections as $connection)
                @php($here = $connection->endOf($asset))
                @php($there = \App\Models\Connection::otherEnd($here))
                @php($other = $there === 'a' ? $connection->aAsset : $connection->zAsset)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="connection-{{ $connection->public_id }}">
                    <span>
                        <span class="font-mono">{{ $connection->{$here.'_port'} ?? 'A port' }}</span>
                        to
                        @if ($other && auth()->user()->can('assets.view'))
                            <a href="{{ route('assets.show', $other) }}" class="font-medium hover:underline">{{ $connection->describe($there) }}</a>
                        @else
                            <span class="font-medium">{{ $connection->describe($there) }}</span>
                        @endif
                        @if ($cable = $connection->cableSummary())<span class="text-gray-500">· {{ $cable }}</span>@endif
                        @if ($connection->note)<span class="block text-xs text-gray-500">{{ $connection->note }}</span>@endif
                    </span>
                    <span class="flex items-center gap-1">
                        {{ ($this->traceAction)(['connection' => $connection->public_id]) }}
                        {{ ($this->editConnectionAction)(['connection' => $connection->public_id]) }}
                        {{ ($this->disconnectAction)(['connection' => $connection->public_id]) }}
                    </span>
                </li>
            @endforeach
        </ul>
    @endif

    <x-filament-actions::modals />
</section>
