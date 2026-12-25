@php($rows = array_filter(['Place' => $section['place'], 'Coordinates' => $section['coordinates'], 'Time zone' => $section['time_zone'], 'Postal code' => $section['postal']]))
@if ($rows === [])
    <p class="text-gray-600 dark:text-gray-400">GeoLite2 has no location for this address.</p>
@else
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        @foreach ($rows as $label => $value)
            <div class="min-w-0"><dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="text-gray-800 break-words dark:text-gray-100">{{ $value }}</dd></div>
        @endforeach
    </dl>
@endif
