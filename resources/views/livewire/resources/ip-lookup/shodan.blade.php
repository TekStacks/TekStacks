@php($fields = array_filter(['Open ports' => 'ports', 'Host names' => 'hostnames', 'Tags' => 'tags', 'Software' => 'cpes', 'Known vulnerabilities' => 'vulns'], fn (string $field) => $section[$field] !== []))
@if ($fields === [])
    <p class="text-gray-600 dark:text-gray-400">Shodan InternetDB knows of no open ports or vulnerabilities on this address.</p>
@else
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        @foreach ($fields as $label => $field)
            <div class="min-w-0"><dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="text-gray-800 break-words dark:text-gray-100">{{ implode(', ', $section[$field]).($section["more_{$field}"] > 0 ? ' and '.$section["more_{$field}"].' more' : '') }}</dd></div>
        @endforeach
    </dl>
@endif
