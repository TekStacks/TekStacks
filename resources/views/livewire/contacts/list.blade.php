<section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">People</h2>
        {{ $this->addAction }}
    </div>
    @if ($contacts->isEmpty())
        <p class="mt-4 text-sm text-gray-500">No one recorded yet: add who to call there, who approves changes and who pays.</p>
    @else
        <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
            @foreach ($contacts as $contact)
                <li class="flex flex-wrap items-start justify-between gap-3 py-3" wire:key="contact-{{ $contact->public_id }}">
                    <div class="min-w-0">
                        <p class="font-medium text-gray-800 dark:text-gray-100">{{ $contact->name }}
                            @if ($contact->role)<span class="font-normal text-gray-500">· {{ $contact->role }}</span>@endif
                            @if ($contact->is_primary)<x-filament::badge color="info" class="ml-1 inline-flex">Main contact</x-filament::badge>@endif
                        </p>
                        <p class="mt-0.5 flex flex-wrap gap-x-4 text-gray-600 dark:text-gray-400">
                            @if ($contact->email)<a href="mailto:{{ $contact->email }}" class="underline">{{ $contact->email }}</a>@endif
                            @if ($contact->phone)<a href="tel:{{ $contact->phone }}">{{ $contact->phone }}</a>@endif
                            @if ($contact->mobile)<a href="tel:{{ $contact->mobile }}">{{ $contact->mobile }} (mobile)</a>@endif
                        </p>
                        @if ($contact->notes)<p class="mt-1 whitespace-pre-line text-gray-500">{{ $contact->notes }}</p>@endif
                    </div>
                    <div class="flex items-center gap-1">
                        {{ ($this->editAction)(['contact' => $contact->public_id]) }}
                        {{ ($this->deleteAction)(['contact' => $contact->public_id]) }}
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
    <x-filament-actions::modals />
</section>
