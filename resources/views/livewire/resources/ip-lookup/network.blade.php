@php($rows = array_filter(['Owner' => $section['owner'], 'Network name' => $section['name'], 'Range' => $section['range'], 'Blocks' => implode(', ', $section['cidrs']),
    'Abuse contact' => implode(', ', $section['abuse']), 'Type' => $section['type'], 'Country' => $section['country'], 'Handle' => $section['handle'],
    'Registry' => $section['registry'], 'Registered' => $section['registered'], 'Last changed' => $section['updated']]))
<dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
    @foreach ($rows as $label => $value)
        <div class="min-w-0"><dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="text-gray-800 break-words dark:text-gray-100">{{ $value }}</dd></div>
    @endforeach
</dl>
