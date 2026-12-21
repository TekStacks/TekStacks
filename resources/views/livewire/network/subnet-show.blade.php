<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div data-shot="subnet-title">
            <a href="{{ route('network.subnets') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Subnets</a>
            @if ($parent)
                <span class="text-sm text-gray-400">/</span>
                <a href="{{ route('network.subnets.show', $parent) }}" class="font-mono text-sm text-gray-600 hover:underline dark:text-gray-400" title="{{ $parent->name }}">{{ $parent->network }}</a>
            @endif
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold"><span class="font-mono">{{ $subnet->network }}</span> {{ $subnet->name }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                <x-filament::badge :color="$subnet->is_private ? 'gray' : 'info'">{{ $subnet->is_private ? 'Private' : 'Public' }}</x-filament::badge>
                <span>
                    {{ \App\Network\Placement::names($subnet->effectiveLocations()) }}
                    @if ($subnet->vlan) · VLAN {{ $subnet->vlan->label() }} @endif
                    @if ($subnet->circuit) · IP block of <a href="{{ route('network.circuits.show', $subnet->circuit) }}" class="hover:underline">{{ $subnet->circuit->label() }}</a>@endif
                </span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2" data-shot-hide>
            {{ $this->addAddressAction }}
            {{ $this->editAction }}
            {{ $this->deleteAction }}
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800 lg:col-span-2">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Settings</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-gray-500">Gateway</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $subnet->gateway ?? 'None' }}</dd></div>
                <div><dt class="text-xs text-gray-500">DNS servers</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $subnet->dns_servers ?? 'None' }}</dd></div>
                <div><dt class="text-xs text-gray-500">DHCP pool</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $subnet->dhcp_start ? $subnet->dhcp_start.' to '.$subnet->dhcp_end : 'None' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Usable addresses</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ inet_ntop($subnet->cidr()->firstHost()) }} to {{ inet_ntop($subnet->cidr()->lastHost()) }}</dd></div>
            </dl>
            @if (filled($subnet->description))
                <p class="mt-4 whitespace-pre-line text-sm">{{ $subnet->description }}</p>
            @endif
        </section>

        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Recorded</h2>
            <p class="mt-2 text-gray-800 dark:text-gray-100">{{ $fill }}</p>
            @if ($percent !== null)
                <div class="mt-2 h-2 rounded-full bg-gray-100 dark:bg-gray-700">
                    <div class="h-2 rounded-full {{ $percent >= 90 ? 'bg-red-500' : ($percent >= 75 ? 'bg-yellow-500' : 'bg-blue-600') }}" style="width: {{ $percent }}%"></div>
                </div>
            @endif
            <h2 class="mt-5 text-sm font-semibold text-gray-500 dark:text-gray-400">Next free</h2>
            @if ($free === [])
                <p class="mt-2 text-sm text-gray-500">No free address outside the DHCP pool.</p>
            @else
                <ul class="mt-2 flex flex-wrap gap-2">
                    @foreach ($free as $address)
                        <li>
                            @can('network.manage')
                                <button type="button" wire:click="mountAction('addAddress', { address: @js($address) })" title="Record {{ $address }}"
                                        class="rounded-md bg-gray-100 px-2 py-1 font-mono text-sm text-gray-800 hover:bg-blue-100 dark:bg-gray-700 dark:text-gray-100 dark:hover:bg-blue-500/20">{{ $address }}</button>
                            @else
                                <span class="rounded-md bg-gray-100 px-2 py-1 font-mono text-sm text-gray-800 dark:bg-gray-700 dark:text-gray-100">{{ $address }}</span>
                            @endcan
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-gray-500">Leaving out the gateway and the DHCP pool.</p>
            @endif
        </section>
    </div>

    @if ($children->isNotEmpty())
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Subnets inside</h2>
                {{ $this->addSubnetAction }}
            </div>
            <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($children as $child)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span><a href="{{ route('network.subnets.show', $child) }}" class="font-mono font-medium hover:underline">{{ $child->network }}</a> {{ $child->name }}
                            <span class="text-xs text-gray-500">{{ \App\Network\Placement::names($child->effectiveLocations()) }}@if ($child->vlan) · VLAN {{ $child->vlan->label() }}@endif</span></span>
                        <span class="text-xs text-gray-500">{{ $child->fillLine() }}</span>
                    </li>
                @endforeach
            </ul>
            <h3 class="mt-4 text-xs font-semibold text-gray-500 dark:text-gray-400">Free</h3>
            @if ($freeBlocks === [])
                <p class="mt-1 text-sm text-gray-500">Every address is in a subnet.</p>
            @else
                <ul class="mt-2 flex flex-wrap gap-2">
                    @foreach ($freeBlocks as $block)
                        <li>
                            @can('network.manage')
                                <button type="button" wire:click="mountAction('addSubnet', { network: @js((string) $block) })" title="Add {{ $block }}"
                                        class="rounded-md bg-gray-100 px-2 py-1 font-mono text-sm text-gray-800 hover:bg-blue-100 dark:bg-gray-700 dark:text-gray-100 dark:hover:bg-blue-500/20">{{ $block }}</button>
                            @else
                                <span class="rounded-md bg-gray-100 px-2 py-1 font-mono text-sm text-gray-800 dark:bg-gray-700 dark:text-gray-100">{{ $block }}</span>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Named ranges</h2>
            <div class="flex items-center gap-2">
                @if ($children->isEmpty()){{ $this->addSubnetAction }}@endif
                {{ $this->addRangeAction }}
            </div>
        </div>
        @if ($ranges->isEmpty())
            <p class="mt-2 text-sm text-gray-500">None. Name a run of addresses, such as printers .50 to .99 or phones, to see how full it is and its next free address.</p>
        @else
            <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($ranges as $range)
                    @php($next = $range->nextFree())
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="range-{{ $range->public_id }}">
                        <span>
                            <span class="font-medium text-gray-800 dark:text-gray-100">{{ $range->name }}</span>
                            <span class="font-mono text-gray-600 dark:text-gray-400">{{ $range->start_address }} to {{ $range->end_address }}</span>
                            <span class="text-xs text-gray-500">· {{ number_format($range->recorded()) }}{{ $range->size() < PHP_INT_MAX ? ' of '.number_format($range->size()) : '' }} recorded</span>
                            @if ($range->note)<span class="block text-xs text-gray-500">{{ $range->note }}</span>@endif
                        </span>
                        <span class="flex items-center gap-2">
                            @if ($next)
                                @can('network.manage')
                                    <button type="button" wire:click="mountAction('addAddress', { address: @js($next) })" title="Record {{ $next }}"
                                            class="rounded-md bg-gray-100 px-2 py-1 font-mono text-xs text-gray-800 hover:bg-blue-100 dark:bg-gray-700 dark:text-gray-100 dark:hover:bg-blue-500/20">Next free {{ $next }}</button>
                                @else
                                    <span class="font-mono text-xs text-gray-500">Next free {{ $next }}</span>
                                @endcan
                            @else
                                <span class="text-xs text-amber-600">Full</span>
                            @endif
                            {{ ($this->editRangeAction)(['range' => $range->public_id]) }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{ $this->table }}

    <x-changes.touching :subject="$subnet" />

    <x-filament-actions::modals />
</div>
