<div class="space-y-2">
    {{ $this->table }}
    @if ($missing > 0)
        <p class="text-sm text-gray-600 dark:text-gray-400">
            {{ $missing }} {{ Str::plural('piece', $missing) }} of equipment {{ $missing === 1 ? 'has' : 'have' }} no purchase date, so no end of life.
        </p>
    @endif
</div>
