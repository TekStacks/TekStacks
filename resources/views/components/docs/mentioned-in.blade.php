@props(['names'])
@php
    $tenant = app(\App\Tenancy\Tenancy::class)->tenant();
    $pages = $tenant->hasFeature(\App\Features\Feature::Documentation) && auth()->user()->can('docs.view')
        ? \App\Docs\References::pagesMentioning(...(array) $names)
        : collect();
@endphp
@if ($pages->isNotEmpty())
    <section {{ $attributes->merge(['class' => 'rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800']) }}>
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Documented in</h2>
        <ul class="mt-3 space-y-1 text-sm">
            @foreach ($pages as $page)
                <li><a href="{{ route('docs.show', $page) }}" class="hover:underline">{{ $page->title }}</a></li>
            @endforeach
        </ul>
    </section>
@endif
