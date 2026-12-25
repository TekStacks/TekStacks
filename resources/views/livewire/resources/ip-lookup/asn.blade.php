@if ($section['asn'] === null)
    <p class="text-gray-600 dark:text-gray-400">No AS announces this address.</p>
@else
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        @foreach (array_filter(['Owner' => $section['owner'], 'AS name' => $section['name'], 'Abuse contact' => implode(', ', $section['abuse']), 'Country' => $section['country'],
            'Handle' => $section['handle'], 'Registry' => $section['registry'], 'Registered' => $section['registered'], 'Last changed' => $section['updated']]) as $label => $value)
            <div class="min-w-0"><dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="text-gray-800 break-words dark:text-gray-100">{{ $value }}</dd></div>
        @endforeach
    </dl>
@endif
