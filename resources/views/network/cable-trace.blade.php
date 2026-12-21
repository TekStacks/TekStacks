@php
    $end = function ($connection, $e) {
        $asset = $e === 'a' ? $connection->aAsset : $connection->zAsset;
        $circuit = $e === 'a' ? $connection->aCircuit : $connection->zCircuit;
        return ['asset' => $asset, 'circuit' => $circuit, 'port' => $connection->{$e.'_port'}, 'side' => $connection->sideOf($e),
            'panel' => $asset?->network_role === 'patch_panel'];
    };
    $first = $hops ? $end($hops[0]['connection'], $hops[0]['from']) : null;
    $last = $hops ? $end($hops[count($hops) - 1]['connection'], $hops[count($hops) - 1]['to']) : null;
    $name = fn ($e) => $e['asset']?->name ?: $e['asset']?->networkName() ?? ($e['circuit'] ? 'circuit '.$e['circuit']->label() : 'an unrecorded end');
    $panels = max(0, count($hops) - 1);
    $icon = fn ($e) => match (true) {
        $e['circuit'] !== null => 'heroicon-o-globe-alt',
        $e['panel'] => 'heroicon-o-squares-2x2',
        in_array($e['asset']?->network_role, ['switch', 'router', 'firewall'], true) => 'heroicon-o-server-stack',
        in_array($e['asset']?->type?->key, ['desktop', 'laptop'], true) => 'heroicon-o-computer-desktop',
        default => 'heroicon-o-cpu-chip',
    };
@endphp
@if ($first)
    <p class="text-sm text-gray-600 dark:text-gray-400">
        The cable run from <span class="font-medium text-gray-800 dark:text-gray-100">{{ $name($first) }}</span> to <span class="font-medium text-gray-800 dark:text-gray-100">{{ $name($last) }}</span>:
        {{ trans_choice('{1} one cable|[2,*] :count cables', count($hops)) }}{{ $panels ? ' through '.trans_choice('{1} one patch panel|[2,*] :count patch panels', $panels) : '' }}.
    </p>
@endif
<ol class="mt-4 text-sm">
    @foreach ($hops as $i => $hop)
        @php($from = $end($hop['connection'], $hop['from']))
        @php($to = $end($hop['connection'], $hop['to']))
        @if ($i === 0)
            <li>@include('network.cable-trace-end', ['e' => $from, 'icon' => $icon($from), 'through' => false])</li>
        @endif
        <li class="ml-4 flex items-center gap-3 border-l-2 border-blue-400 py-3 pl-6 dark:border-blue-500">
            <span class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs text-blue-800 dark:bg-blue-500/10 dark:text-blue-200">
                <span class="font-semibold">Cable</span> · {{ $hop['connection']->cableSummary() ?? 'not described' }}
            </span>
        </li>
        <li>@include('network.cable-trace-end', ['e' => $to, 'icon' => $icon($to), 'through' => $to['panel'] && isset($hops[$i + 1])])</li>
    @endforeach
</ol>
@if (count($hops) >= \App\Network\CableTrace::MAX_HOPS)
    <p class="mt-3 text-xs text-amber-600">The path is longer than {{ \App\Network\CableTrace::MAX_HOPS }} cables; the rest is not shown.</p>
@endif
