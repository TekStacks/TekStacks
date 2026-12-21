@if ($ports->isEmpty())
    <p class="text-sm text-gray-500">No port records this VLAN yet. Set a port's VLANs by clicking it on its equipment's port map.</p>
@else
    <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
        @foreach ($ports as $port)
            <li class="flex flex-wrap items-center justify-between gap-2 py-1.5">
                <a href="{{ route('network.ports', $port->asset) }}" class="font-medium hover:underline">{{ $port->asset->networkName() }}, {{ $port->label() }}</a>
                <span class="text-gray-500">{{ $port->native_vlan_id === $vlan->getKey() ? ($port->carriesTags() ? 'Native' : 'Untagged') : 'Tagged'.($port->tagged_all ? ' (all VLANs)' : '') }}</span>
            </li>
        @endforeach
    </ul>
@endif
