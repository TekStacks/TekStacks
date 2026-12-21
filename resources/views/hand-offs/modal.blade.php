@if ($handOff)
    <div class="space-y-5" @if ($state !== 'ended') wire:poll.2s="pollHandOff" @endif x-data x-on:modal-closed.window="$wire.closeHandOff()">
        <p class="text-sm text-gray-600 dark:text-gray-300">Scan this with your phone's camera. No sign in: the link does one thing, <span class="font-medium text-gray-800 dark:text-gray-100">{{ lcfirst($task) }}</span>, and works for {{ \App\Models\PhoneHandOff::MINUTES }} minutes on the first phone that opens it.</p>

        <div class="flex justify-center">
            <div @class(['rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200 transition dark:ring-gray-700', 'opacity-30 grayscale' => $state === 'ended'])>
                <img src="{{ $qr }}" alt="QR code for the phone link" class="h-52 w-52">
            </div>
        </div>

        <div class="text-center">
            <p class="text-xs text-gray-500 dark:text-gray-400">Or type this on your phone</p>
            <p class="mt-1 select-all break-all font-mono text-sm font-medium text-gray-800 dark:text-gray-100">{{ $short }}</p>
        </div>

        <div role="status" aria-live="polite" @class([
            'flex items-center justify-center gap-2 rounded-xl px-4 py-3 text-sm font-medium',
            'bg-gray-50 text-gray-700 dark:bg-white/5 dark:text-gray-200' => $state === 'waiting',
            'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300' => $state === 'connected',
            'bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-300' => $state === 'received',
            'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300' => $state === 'ended',
        ])>
            @if ($state === 'waiting')
                <span class="relative flex h-2.5 w-2.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-400 opacity-75 motion-reduce:hidden"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-blue-500"></span></span>
            @elseif ($state === 'ended')
                <x-filament::icon icon="heroicon-m-clock" class="h-4 w-4" />
            @else
                <x-filament::icon icon="heroicon-m-check-circle" class="h-4 w-4" />
            @endif
            <span class="break-all">{{ $status }}</span>
        </div>
    </div>
@else
    <p class="text-sm text-gray-600 dark:text-gray-300">This link has ended. Close this and click Use your phone again.</p>
@endif
