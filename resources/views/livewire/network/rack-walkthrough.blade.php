<div class="mx-auto max-w-lg space-y-4">
    <div>
        <a href="{{ route('network.racks.show', $rack) }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">{{ $rack->name }}</a>
        <h1 class="mt-1 text-2xl font-bold text-gray-800 dark:text-gray-100">Walk through the rack</h1>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">From the top down, one place at a time. Scan the tag, serial or QR label on what is in front of you to put it at this U, add something new, or skip.</p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <x-filament::button color="gray" size="sm" wire:click="switchFace" icon="heroicon-m-arrows-right-left">{{ $face === 'front' ? 'Front' : 'Rear' }}, switch to {{ $face === 'front' ? 'rear' : 'front' }}</x-filament::button>
        @if ($canAddPhotos)
            <label class="hidden cursor-pointer items-center gap-1 rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 shadow-xs ring-1 ring-gray-950/10 camera:inline-flex dark:bg-white/5 dark:text-gray-200 dark:ring-white/20">
                <x-filament::icon icon="heroicon-m-camera" class="h-4 w-4" />
                <span wire:loading.remove wire:target="photo">Take a rack photo</span>
                <span wire:loading wire:target="photo">Saving</span>
                <input type="file" wire:model="photo" accept="image/*" capture="environment" class="sr-only">
            </label>
            <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 shadow-xs ring-1 ring-gray-950/10 camera:hidden dark:bg-white/5 dark:text-gray-200 dark:ring-white/20">
                <x-filament::icon icon="heroicon-m-arrow-up-tray" class="h-4 w-4" />
                <span wire:loading.remove wire:target="photo">Upload a rack photo</span>
                <span wire:loading wire:target="photo">Saving</span>
                <input type="file" wire:model="photo" accept="image/*" class="sr-only">
            </label>
            <span class="camera:hidden">{{ $this->phonePhotosAction }}</span>
        @endif
    </div>
    @error('photo')<p class="text-sm text-red-600">{{ $message }}</p>@enderror

    @if ($said)
        <p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800 dark:bg-green-500/10 dark:text-green-300" role="status">{{ $said }}</p>
    @endif

    <section class="rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
        <div class="flex items-baseline justify-between">
            <p class="text-3xl font-bold text-gray-800 dark:text-gray-100">U{{ $rack->label($u) }}@if ($row && $row['span'] > 1)<span class="text-lg font-semibold text-gray-500"> to U{{ $rack->label($u - $row['span'] + 1) }}</span>@endif</p>
            <p class="text-sm text-gray-500">{{ $position }} of {{ $stops }}</p>
        </div>

        @if ($row && ($row['asset'] || $row['item']))
            @php($thing = $row['asset'] ?? $row['item'])
            <div class="mt-4 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                <p class="font-semibold text-gray-800 dark:text-gray-100">
                    @if ($row['asset'])<a href="{{ route('assets.show', $row['asset']) }}" class="hover:underline">{{ $thing->networkName() }}</a>@else{{ $thing->networkName() }}@endif
                </p>
                <p class="mt-1 text-sm text-gray-500">
                    {{ $row['span'] }}U{{ $row['ghost'] ? ', full depth, mounted on the '.($face === 'front' ? 'rear' : 'front') : '' }}@if ($row['asset'] && $row['asset']->serial_number) · {{ $row['asset']->serial_number }}@endif
                </p>
            </div>
            <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">Already recorded here. Check it matches what you see, then go on.</p>
        @else
            <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">Nothing recorded at this U.</p>
            @if ($canManage)
                <div class="mt-4 space-y-3" x-data="{ code: '' }">
                    <div class="hidden camera:block">
                        <x-filament::button class="w-full" size="lg" icon="heroicon-m-qr-code"
                            x-on:click="if (! window.tekScanStart) { alert('The scanner has not loaded. Close this tab and open the site again.'); return } tekScanStart({ title: 'Scan what is at U{{ $rack->label($u) }}' }).then(v => { if (v) $wire.found(v) })">Scan what is here</x-filament::button>
                    </div>
                    <div class="camera:hidden">{{ $this->phoneScanAction }}</div>
                    <form class="flex gap-2" x-on:submit.prevent="$wire.found(code); code = ''">
                        <input type="text" x-model="code" placeholder="Or type a tag or serial" autocomplete="off" data-1p-ignore data-lpignore="true"
                               class="block w-full rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900">
                        <x-filament::button type="submit" color="gray">Find</x-filament::button>
                    </form>
                    @error('code')<p class="text-sm text-red-600">{{ $message }}</p>@enderror

                    @if ($unknown !== null)
                        <div class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                            <p>Nothing matches <span class="font-mono">{{ $unknown }}</span>.</p>
                            <a href="{{ route('assets.create', ['rack' => $rack->public_id, 'u' => $u, 'face' => $face, 'tag' => $unknown]) }}" class="mt-1 inline-block font-semibold underline">Add it as new equipment here</a>
                        </div>
                    @endif
                    @if ($moving)
                        <div class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                            <p>{{ $moving->networkName() }} is recorded {{ $moving->rack ? 'in '.$moving->rack->name.' at '.$moving->rackPosition() : 'on a shelf' }}.</p>
                            <button type="button" wire:click="moveHere" class="mt-1 font-semibold underline">Move it here</button>
                        </div>
                    @endif

                    <a href="{{ route('assets.create', ['rack' => $rack->public_id, 'u' => $u, 'face' => $face]) }}" class="block text-center text-sm font-medium text-violet-600 hover:underline dark:text-violet-400">Add new equipment at this U</a>
                </div>
            @endif
        @endif
    </section>

    <div class="flex gap-2">
        <x-filament::button color="gray" class="flex-1" wire:click="previous" :disabled="$position <= 1" icon="heroicon-m-arrow-up">Up</x-filament::button>
        <x-filament::button color="gray" class="flex-1" wire:click="next" :disabled="$position >= $stops" icon="heroicon-m-arrow-down">{{ $row && ($row['asset'] || $row['item']) ? 'Next' : 'Skip' }}</x-filament::button>
    </div>
    @if ($position >= $stops)
        <p class="text-center text-sm text-gray-600 dark:text-gray-400">That is the bottom of the {{ $face }}. <a href="{{ route('network.racks.show', $rack) }}" class="font-medium underline">See the rack</a>@if ($face === 'front') or <button type="button" wire:click="switchFace" class="font-medium underline">walk the rear</button>@endif.</p>
    @endif
    <x-filament-actions::modals />
</div>
