@if ($section['route'])
    @php($route = $section['route'])
    @php($rpki = ['valid' => ['Valid', 'success'], 'invalid' => ['Invalid', 'danger'], 'invalid_asn' => ['Invalid origin', 'danger'], 'invalid_length' => ['Invalid length', 'danger'], 'unknown' => ['No ROA covers it', 'gray']])
    @php($ases = fn (array $asns, int $more) => implode(', ', array_map(fn (int $asn) => "AS{$asn}", $asns)).($more > 0 ? " and {$more} more" : ''))
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        @foreach (array_filter([
            'Prefix' => $route['prefix'],
            'Origin' => implode(', ', array_map(fn (array $as) => trim("AS{$as['asn']} ".($as['holder'] ?? '')), $route['asns'])),
            'Visibility' => $route['seeing'] !== null && $route['peers'] !== null ? "Seen by {$route['seeing']} of {$route['peers']} RIS peers" : null,
            'First seen' => $route['first_seen'],
            'Last seen' => $route['last_seen'],
        ]) as $label => $value)
            <div class="min-w-0"><dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="text-gray-800 break-words dark:text-gray-100">{{ $value }}</dd></div>
        @endforeach
        @if ($route['rpki'])
            <div class="min-w-0">
                <dt class="text-xs text-gray-500 dark:text-gray-400">RPKI</dt>
                <dd class="mt-0.5"><x-filament::badge :color="$rpki[$route['rpki']][1] ?? 'warning'" class="w-fit">{{ $rpki[$route['rpki']][0] ?? ucfirst(str_replace('_', ' ', $route['rpki'])) }}</x-filament::badge></dd>
            </div>
        @endif
        @if ($route['roas'] !== [])
            <div class="min-w-0">
                <dt class="text-xs text-gray-500 dark:text-gray-400">Covering ROAs</dt>
                @foreach ($route['roas'] as $roa)
                    <dd class="text-gray-800 break-words dark:text-gray-100">{{ "{$roa['prefix']} by AS{$roa['origin']}".($roa['max_length'] !== null ? ", max length {$roa['max_length']}" : '') }}</dd>
                @endforeach
            </div>
        @endif
        @foreach (array_filter([
            'Origin announces' => $route['announced'] === 1 ? '1 prefix' : number_format($route['announced']).' prefixes',
            'Upstream' => $ases($route['neighbors']['upstream'], $route['neighbors']['more']['upstream']),
            'Downstream' => $ases($route['neighbors']['downstream'], $route['neighbors']['more']['downstream']),
        ]) as $label => $value)
            <div class="min-w-0"><dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="text-gray-800 break-words dark:text-gray-100">{{ $value }}</dd></div>
        @endforeach
    </dl>
@else
    <p class="text-gray-600 dark:text-gray-400">RIPEstat sees no route announced for this address.</p>
@endif
