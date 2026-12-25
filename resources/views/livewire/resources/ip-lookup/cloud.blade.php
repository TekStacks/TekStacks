<ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
    @foreach ($section['lists'] as $list)
        <li class="py-2 first:pt-0 last:pb-0">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-gray-800 dark:text-gray-100">{{ $list['provider'] }}</span>
                @if ($list['status'] === 'in')
                    <x-filament::badge color="info">In its ranges</x-filament::badge>
                @elseif ($list['status'] === 'out')
                    <x-filament::badge color="gray">Not in its ranges</x-filament::badge>
                @else
                    <x-filament::badge color="warning">List could not be read</x-filament::badge>
                @endif
            </div>
            @foreach ($list['matches'] as $match)
                <p class="mt-1 font-mono text-xs break-words text-gray-600 dark:text-gray-400">{{ $match }}</p>
            @endforeach
        </li>
    @endforeach
</ul>
