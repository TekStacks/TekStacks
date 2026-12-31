@props(['previous' => null, 'next' => null])
@if ($previous || $next)
    <nav aria-label="Previous and next page" class="grid gap-4 sm:grid-cols-2">
        @foreach (array_filter(['prev' => $previous, 'next' => $next]) as $rel => $step)
            <a href="{{ route('docs.show', $step) }}" rel="{{ $rel }}" @class([
                'group flex min-w-0 items-center gap-3 rounded-xl bg-white p-4 shadow-xs hover:bg-gray-50 dark:bg-gray-800 dark:hover:bg-gray-700/50',
                'flex-row-reverse text-right sm:col-start-2' => $rel === 'next',
            ])>
                <x-filament::icon :icon="$rel === 'prev' ? 'heroicon-m-arrow-left' : 'heroicon-m-arrow-right'" class="h-5 w-5 shrink-0 text-gray-400" />
                <span class="min-w-0 flex-1">
                    <span class="block text-xs text-gray-600 dark:text-gray-400">{{ $rel === 'prev' ? 'Previous' : 'Next' }}</span>
                    <span data-title class="block font-medium wrap-anywhere text-blue-600 group-hover:underline dark:text-blue-400">{{ $step->title }}</span>
                </span>
            </a>
        @endforeach
    </nav>
@endif
