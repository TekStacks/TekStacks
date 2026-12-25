@if ($section['route'])
    @php($route = $section['route'])
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        @foreach ($route['asns'] as $as)
            <div class="min-w-0"><dt class="text-xs text-gray-500 dark:text-gray-400">Announced by</dt><dd class="text-gray-800 break-words dark:text-gray-100">AS{{ $as['asn'] }}@if ($as['name']) {{ $as['name'] }}@endif</dd></div>
        @endforeach
        @foreach (array_filter(['Announced block' => $route['prefix'], 'Country' => $route['country'], 'Registry' => $route['registry'], 'Allocated' => $route['allocated']]) as $label => $value)
            <div class="min-w-0"><dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="text-gray-800 break-words dark:text-gray-100">{{ $value }}</dd></div>
        @endforeach
    </dl>
@else
    <p class="text-gray-600 dark:text-gray-400">No route on the internet carries this address.</p>
@endif
