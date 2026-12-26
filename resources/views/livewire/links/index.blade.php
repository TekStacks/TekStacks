<div class="space-y-6">
    <x-heading title="Links">
        <p>The addresses your team opens every day: admin portals, vendor sites, dashboards and consoles, shared by everyone here. Each says how to sign in and where the password is, never the password. Star the ones you use most to keep them at the top of Bookmarks. Equipment management addresses show below, from the equipment itself.</p>
    </x-heading>
    {{ $this->table }}

    @if ($consoles->isNotEmpty())
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Equipment management addresses</h2>
            <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($consoles as $asset)
                    <li class="flex flex-wrap items-baseline justify-between gap-2 py-2" wire:key="console-{{ $asset->public_id }}">
                        <a href="{{ route('assets.show', $asset) }}" class="font-medium hover:underline">{{ $asset->networkName() }}</a>
                        <span class="text-gray-600 dark:text-gray-400">
                            {{ $asset->type?->name }}@if ($asset->location) · {{ $asset->location->name }}@endif ·
                            <a href="{{ $asset->specs['management_url'] }}" target="_blank" rel="noopener noreferrer" class="break-all hover:underline">{{ $asset->specs['management_url'] }}</a>
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
