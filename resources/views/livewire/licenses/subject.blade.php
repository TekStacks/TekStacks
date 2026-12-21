<section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Software</h2>
        {{ $this->giveSeatAction }}
    </div>
    @if ($seats->isEmpty())
        <p class="mt-4 text-sm text-gray-500">No license seats.</p>
    @else
        <ul class="mt-4 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
            @foreach ($seats as $seat)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="seat-{{ $seat->public_id }}">
                    <a href="{{ route('software.show', $seat->license->software) }}" class="font-medium hover:underline">{{ $seat->license->label() }}</a>
                    <span class="flex items-center gap-2 text-gray-600 dark:text-gray-400">
                        @if ($seat->license->status === 'cancelled')<x-filament::badge color="gray">Canceled</x-filament::badge>@elseif ($line = $seat->license->expiryLine())<span>{{ $line }}</span>@endif
                        {{ ($this->takeBackAction)(['seat' => $seat->public_id]) }}
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
    <x-filament-actions::modals />
</section>
