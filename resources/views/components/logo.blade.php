@props(['wordmark' => true])

@php($gradient = 'tekstacks-logo-'.\Illuminate\Support\Str::random(6))
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2']) }}>
    <svg class="shrink-0" width="32" height="32" viewBox="0 0 32 32" aria-hidden="true">
        <defs>
            <linearGradient id="{{ $gradient }}" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#93c5fd" />
                <stop offset="1" stop-color="#2563eb" />
            </linearGradient>
        </defs>
        <rect x="4" y="20" width="24" height="6" rx="2" fill="url(#{{ $gradient }})" />
        <rect x="7" y="12" width="18" height="6" rx="2" fill="url(#{{ $gradient }})" opacity=".8" />
        <rect x="10" y="4" width="12" height="6" rx="2" fill="url(#{{ $gradient }})" opacity=".6" />
    </svg>
    @if ($wordmark)
        <span class="text-xl font-bold text-gray-800 dark:text-gray-100">TekStacks</span>
    @endif
</span>
