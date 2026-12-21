@php($tel = fn (?string $phone) => $phone ? '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', $phone)).'" class="hover:underline">'.e($phone).'</a>' : null)
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            @can('catalog.manage')
                <a href="{{ route('configure.vendors') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Vendors</a>
            @endcan
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $vendor->name }}</h1>
            @if ($vendor->provides || $vendor->archived_at)
                <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">
                    {{ $vendor->provides }}
                    @if ($vendor->archived_at)<span class="rounded bg-gray-200 px-1.5 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-300">Archived</span>@endif
                </p>
            @endif
        </div>
        <div class="flex items-center gap-2">{{ $this->editAction }}</div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Where</h2>
            <dl class="mt-3 space-y-3 text-sm">
                <div><dt class="text-xs text-gray-500">Address</dt><dd class="whitespace-pre-line text-gray-800 dark:text-gray-100">{{ $vendor->address ?? 'Not recorded' }}</dd></div>
                @if ($vendor->website)<div><dt class="text-xs text-gray-500">Website</dt><dd><a href="{{ $vendor->website }}" target="_blank" rel="noopener noreferrer" class="break-all text-blue-600 hover:underline dark:text-blue-400">{{ $vendor->website }}</a></dd></div>@endif
                @if ($vendor->account_number)<div><dt class="text-xs text-gray-500">Our account number</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $vendor->account_number }}</dd></div>@endif
            </dl>
        </section>

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800 lg:col-span-2">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Contacts</h2>
        @if ($contacts->isEmpty())
            <p class="mt-3 text-sm text-gray-500">None recorded yet. Edit the vendor to add their support line, account rep and billing contact.</p>
        @else
            <div class="mt-3 grid gap-x-6 gap-y-5 sm:grid-cols-2">
                @foreach ($contacts as $type => $group)
                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $type }}</h3>
                        <ul class="mt-2 space-y-3">
                            @foreach ($group as $contact)
                                <li class="text-sm" wire:key="vendor-contact-{{ $contact->public_id }}">
                                    @if ($contact->name)<p class="font-medium text-gray-800 dark:text-gray-100">{{ $contact->name }}</p>@endif
                                    @foreach ($contact->phones ?? [] as $phone)
                                        <p>{!! $tel($phone['number']) !!}@if (filled($phone['label'] ?? null)) <span class="text-gray-500">{{ strtolower($phone['label']) }}</span>@endif</p>
                                    @endforeach
                                    @foreach ($contact->emails ?? [] as $email)
                                        <p><a href="mailto:{{ $email['address'] }}" class="break-all hover:underline">{{ $email['address'] }}</a>@if (filled($email['label'] ?? null)) <span class="text-gray-500">{{ strtolower($email['label']) }}</span>@endif</p>
                                    @endforeach
                                    @if ($contact->notes)<p class="mt-1 whitespace-pre-line text-gray-600 dark:text-gray-400">{{ $contact->notes }}</p>@endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
    </div>

    @if (filled($vendor->notes) || $custom !== [])
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Notes and details</h2>
            @if ($custom !== [])
                <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($custom as $row)
                        <div><dt class="text-xs text-gray-500">{{ $row['label'] }}</dt><dd class="whitespace-pre-line text-gray-800 dark:text-gray-100">{{ $row['value'] }}</dd></div>
                    @endforeach
                </dl>
            @endif
            @if (filled($vendor->notes))
                <p class="mt-3 whitespace-pre-line text-sm text-gray-800 dark:text-gray-100">{{ $vendor->notes }}</p>
            @endif
        </section>
    @endif

    @if ($lists !== [])
        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ($lists as $title => $items)
                <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                    <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">{{ $title }}</h2>
                    <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                        @foreach ($items as $item)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2">
                                @if ($item['url'])<a href="{{ $item['url'] }}" class="font-medium hover:underline">{{ $item['label'] }}</a>@else<span class="font-medium">{{ $item['label'] }}</span>@endif
                                <span class="text-gray-600 dark:text-gray-400">{{ $item['detail'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    @endif

    <x-links.on-record :subject="$vendor" />

    <x-filament-actions::modals />
</div>
