@props(['node', 'depth' => 0])
@php
    $over = $node['capacity'] && $node['load'] > $node['capacity'];
    $near = $node['capacity'] && ! $over && $node['load'] > $node['capacity'] * 0.8;
@endphp
<li style="margin-left: {{ $depth * 1.25 }}rem" class="py-1">
    <div class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
        <span>
            <span class="text-gray-400">&#8627;</span>
            <a href="{{ route('assets.show', $node['asset']) }}" class="font-medium hover:underline">{{ $node['asset']->networkName() }}</a>
            <span class="text-xs text-gray-500">{{ collect([$node['feed']->outlet ? 'outlet '.$node['feed']->outlet : null, $node['feed']->side ? $node['feed']->side.' side' : null])->filter()->join(', ') }}</span>
        </span>
        <span @class(['text-xs', 'font-medium text-red-600 dark:text-red-400' => $over, 'font-medium text-amber-600' => $near, 'text-gray-500' => ! $over && ! $near])>
            {{ $node['load'] ? number_format($node['load']).' W' : '' }}{{ $node['capacity'] ? ' of '.number_format($node['capacity']).' W' : '' }}
        </span>
    </div>
</li>
@foreach ($node['children'] as $child)
    <x-network.power-node :node="$child" :depth="$depth + 1" />
@endforeach
