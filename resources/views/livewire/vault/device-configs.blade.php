<div>
    @if ($shown)
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800" x-data="vaultConfigs($wire, @js($copies->pluck('public_id')->all()))">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Config backups</h2>
                {{ $this->saveCopyAction }}
                @if ($this->sealsInBrowser() && auth()->user()->can('secrets.manage'))
                    <x-filament::button type="button" color="gray" size="sm" x-on:click="$dispatch('vault-config-form')">Save a copy</x-filament::button>
                @endif
            </div>
            @if ($modeView = $this->vaultView('configs'))
                @include($modeView)
            @endif
            <p class="mt-1 text-xs text-gray-500">The last {{ $kept }} copies are kept, encrypted. Tick two to compare them.</p>
            @if ($copies->isEmpty())
                <p class="mt-4 text-sm text-gray-500">No copies yet. Save one before your next change.</p>
            @else
                <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                    @foreach ($copies as $copy)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="config-{{ $copy->public_id }}">
                            <label class="flex items-center gap-2">
                                @if ($canSee)<input type="checkbox" class="form-checkbox" value="{{ $copy->public_id }}" x-model="picked" x-bind:disabled="picked.length >= 2 && ! picked.includes(@js($copy->public_id))">@endif
                                <span>
                                    <span class="font-medium text-gray-800 dark:text-gray-100">{{ $copy->created_at->local()->toDayDateTimeString() }}</span>
                                    <span class="text-gray-500">· {{ $copy->createdBy?->name ?? 'Someone' }} · {{ \Illuminate\Support\Number::fileSize($copy->bytes) }}</span>
                                    @if ($copy->note)<span class="block text-gray-600 dark:text-gray-400">{{ $copy->note }}</span>@endif
                                    @if ($copy->change)<span class="block text-gray-600 dark:text-gray-400">{{ ucfirst($copy->change_role) }} <a class="underline" href="{{ route('changes.show', $copy->change) }}">{{ $copy->change->title }}</a></span>@endif
                                </span>
                            </label>
                            @if ($canSee)
                                <span class="flex gap-3">
                                    <button type="button" class="font-medium text-blue-600 hover:underline dark:text-blue-400" x-on:click="view(@js($copy->public_id), @js($copy->created_at->local()->toDayDateTimeString()))">Show</button>
                                    <button type="button" class="font-medium text-blue-600 hover:underline dark:text-blue-400" x-on:click="download(@js($copy->public_id), @js(\Illuminate\Support\Str::slug($asset->asset_tag ?: $asset->name ?: 'device').'-'.$copy->created_at->local()->format('Y-m-d-His').'.txt'))">Download</button>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($canSee)
                    <x-filament::button type="button" color="gray" size="sm" class="mt-3" x-show="picked.length === 2" x-on:click="compare()">Compare the two</x-filament::button>
                @endif
            @endif
            <p class="mt-2 text-sm text-red-600 dark:text-red-400" x-show="error" x-text="error"></p>

            <div x-show="title !== null" x-cloak class="mt-4 rounded-lg border border-gray-200 dark:border-gray-700/60">
                <div class="flex items-center justify-between border-b border-gray-100 px-3 py-2 text-sm dark:border-gray-700/60">
                    <span class="font-medium text-gray-800 dark:text-gray-100" x-text="title"></span>
                    <button type="button" class="text-gray-500 hover:underline" x-on:click="close()">Close</button>
                </div>
                <pre x-show="text !== null" class="max-h-[32rem] overflow-auto p-3 font-mono text-xs text-gray-800 dark:text-gray-100" x-text="text"></pre>
                <div x-show="lines !== null" class="max-h-[32rem] overflow-auto py-2 font-mono text-xs">
                    <template x-for="(line, i) in lines ?? []" :key="i">
                        <div class="whitespace-pre-wrap px-3" :class="line.added ? 'bg-green-500/15 text-green-900 dark:text-green-200' : (line.removed ? 'bg-red-500/15 text-red-900 dark:text-red-200' : 'text-gray-600 dark:text-gray-400')" x-text="(line.added ? '+ ' : (line.removed ? '- ' : '  ')) + line.text"></div>
                    </template>
                </div>
            </div>
            <x-vault.confirm :passkeys="$this->passkeysHere()" :password="auth()->user()->password !== null" :address="$this->passkeyAddress()" />
            <x-filament-actions::modals />
        </section>
    @endif
</div>
