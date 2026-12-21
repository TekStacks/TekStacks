@props(['subject'])
@php($links = \App\Links\Links::on($subject))
@if ($links->isNotEmpty())
    <section {{ $attributes->merge(['class' => 'rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800']) }}>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Links</h2>
            <a href="{{ route('links.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">All links</a>
        </div>
        <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
            @foreach ($links as $link)
                <li class="flex flex-wrap items-baseline justify-between gap-2 py-2" wire:key="link-{{ $link->public_id }}">
                    <x-links.name :link="$link" />
                    <span class="text-gray-600 dark:text-gray-400">{{ collect([$link->signInLine(), ($p = $link->passwordLine()) ? 'password: '.$p : null])->filter()->join(' · ') }}</span>
                </li>
            @endforeach
        </ul>
    </section>
@endif
