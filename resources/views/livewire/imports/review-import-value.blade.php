@if ($text === null)
    <span class="text-gray-400 dark:text-gray-500" aria-hidden="true">-</span><span class="sr-only">Blank</span>
@else
    {{ $text }}
@endif
