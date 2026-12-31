{{-- The title of a page (level 1), a card (2) or a label inside a card (3). `flush` leaves out the space below it, and `id` goes on the title itself. --}}
@props(['title', 'id' => null, 'level' => 1, 'flush' => false, 'before' => null, 'after' => null])

@php
    $tag = 'h'.max(1, min(6, (int) $level));
    $classes = match (true) {
        $level <= 1 => 'text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold',
        $level == 2 => 'text-base leading-6 text-gray-950 dark:text-white font-semibold',
        default => 'text-sm text-gray-800 dark:text-gray-100 font-semibold',
    };
    $helpId = 'help-'.\Illuminate\Support\Str::slug($title).'-'.substr(md5($title.$level), 0, 6);
    $hasHelp = $slot->isNotEmpty();
@endphp

<div {{ $attributes->merge(['class' => match (true) { (bool) $flush => '', $level <= 1 => 'mb-6', default => 'mb-3' }]) }} x-data="{ open: false }">
    <div class="flex items-center gap-2">
        {{ $before }}
        <{{ $tag }}{!! $id === null ? '' : ' id="'.e($id).'"' !!} class="{{ $classes }}">{{ $title }}</{{ $tag }}>
        {{ $after }}
        @if ($hasHelp)
            <button type="button" @click="open = ! open" :aria-expanded="open" aria-controls="{{ $helpId }}"
                    class="text-gray-400 hover:text-blue-500 dark:text-gray-500 dark:hover:text-blue-400 transition-colors"
                    :class="open && 'text-blue-500 dark:text-blue-400'">
                <span class="sr-only">What is this?</span>
                <x-filament::icon icon="heroicon-o-information-circle" class="h-5 w-5" />
            </button>
        @endif
    </div>
    @if ($hasHelp)
        <div id="{{ $helpId }}" x-show="open" x-collapse x-cloak
             class="mt-3 max-w-3xl rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm leading-relaxed text-gray-700 dark:border-blue-500/30 dark:bg-blue-500/10 dark:text-gray-300 [&_p+p]:mt-2">
            {{ $slot }}
        </div>
    @endif
</div>
