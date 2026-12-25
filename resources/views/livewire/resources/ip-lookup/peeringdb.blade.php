@if ($section['asn'] === null)
    <p class="text-gray-600 dark:text-gray-400">No AS announces this address.</p>
@elseif ($section['network'] === null)
    <p class="text-gray-600 dark:text-gray-400">AS{{ $section['asn'] }} is not listed in PeeringDB.</p>
@else
    @php($net = $section['network'])
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        @foreach (array_filter(['Name' => $net['name'], 'Network type' => $net['type'], 'Peering policy' => $net['policy'], 'Website' => $net['website']]) as $label => $value)
            <div class="min-w-0"><dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="text-gray-800 break-words dark:text-gray-100">{{ $value }}</dd></div>
        @endforeach
        @foreach (['Exchanges' => [$net['exchanges'], $net['more_exchanges']], 'Facilities' => [$net['facilities'], $net['more_facilities']]] as $label => [$rows, $more])
            @if ($rows !== [])
                <div class="min-w-0">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                    @foreach ($rows as $row)
                        <dd class="text-gray-800 break-words dark:text-gray-100">{{ $row }}</dd>
                    @endforeach
                    @if ($more > 0)
                        <dd class="text-gray-500 dark:text-gray-400">and {{ $more }} more</dd>
                    @endif
                </div>
            @endif
        @endforeach
    </dl>
@endif
