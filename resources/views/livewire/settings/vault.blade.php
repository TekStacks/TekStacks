<div class="space-y-6">
    <x-heading title="Vault">
        <p>Keep the passwords, tokens, keys and certificates that belong to your equipment and systems on the records that need them, and copies of your network equipment's configs, encrypted, behind their own permissions.</p>
    </x-heading>

    @if (! $available)
        <div class="max-w-2xl rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">The Vault is not on your plan</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">See Billing for the plans that include it.</p>
        </div>
    @else
        <section class="max-w-3xl space-y-3 rounded-xl bg-white p-6 text-sm text-gray-700 shadow-xs dark:bg-gray-800 dark:text-gray-300">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">What it is for</h2>
            <p><strong>The Vault is not a password manager.</strong> It holds the one-off secrets that belong to your own equipment and systems: a BIOS or local administrator password, an SSH key, a certificate for a piece of equipment, the token a server uses to reach your code. Keep logins to websites and online services in a password manager.</p>
            <h2 class="pt-2 text-lg font-semibold text-gray-800 dark:text-gray-100">How it is protected</h2>
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($wording->protection() as $point)
                    <li>{{ $point }}</li>
                @endforeach
            </ul>
        </section>

        <section class="max-w-3xl space-y-4 rounded-xl bg-white p-6 text-sm shadow-xs dark:bg-gray-800">
            @if (count($modes) > 1)
                <fieldset class="space-y-4">
                    <legend class="mb-4 text-lg font-semibold text-gray-800 dark:text-gray-100">Which key encrypts it</legend>
                    @foreach ($modes as $choice)
                        <label class="flex items-start gap-3">
                            <input type="radio" wire:model.live="mode" value="{{ $choice->key() }}" class="form-radio mt-1" @disabled($on && $locked)>
                            <span><strong class="text-gray-800 dark:text-gray-100">{{ $choice->label() }}</strong> {{ $choice->description() }}</span>
                        </label>
                    @endforeach
                </fieldset>
            @endif
            @error('mode')<p class="text-red-600">{{ $message }}</p>@enderror
            @if (count($modes) > 1 && $on && $locked)
                <p class="text-gray-500 dark:text-gray-400">The Vault holds secrets, so its key is fixed. To change it: export, turn the Vault off, turn it on with the other key and add them again.</p>
            @endif

            @if (! $on)
                @if (! $keyReady && $mode === \App\Vault\Vault::TEKSTACKS)
                    <p class="text-red-600">{{ $wording->missingKey() }}</p>
                @endif
                <label class="flex items-start gap-3">
                    <input type="checkbox" wire:model="understood" class="form-checkbox mt-1">
                    <span>I understand the Vault is for secrets that belong to our equipment and systems, not a password manager.</span>
                </label>
                @error('understood')<p class="text-red-600">{{ $message }}</p>@enderror
                @if ($setup = $chosen?->view('settings'))
                    @include($setup)
                @else
                    <x-filament::button type="button" wire:click="turnOn" :disabled="! $keyReady">Turn on the Vault</x-filament::button>
                @endif
            @else
                <p class="text-gray-700 dark:text-gray-300">On since {{ $tenant->vault_enabled_at?->local()->toFormattedDateString() }}. <a class="font-medium text-blue-600 hover:underline dark:text-blue-400" href="{{ route('vault.index') }}">Open the Vault</a></p>
                @if (! $locked && $mode !== $tenant->vault_mode)
                    @if ($setup = $chosen?->view('settings'))
                        @include($setup)
                    @else
                        <x-filament::button type="button" color="gray" wire:click="turnOn" :disabled="! $keyReady">Switch to {{ $wording->serverKey() }}</x-filament::button>
                    @endif
                @endif
                <div class="space-y-2 border-t border-gray-100 pt-4 dark:border-gray-700/60">
                    <label for="vault-copies" class="block font-medium text-gray-800 dark:text-gray-100">Config copies kept per piece of equipment</label>
                    <div class="flex items-center gap-2">
                        <input id="vault-copies" type="number" min="1" max="100" wire:model="copies" class="form-input w-24">
                        <x-filament::button type="button" color="gray" size="sm" wire:click="saveCopies">Save</x-filament::button>
                    </div>
                    @error('copies')<p class="text-red-600">{{ $message }}</p>@enderror
                    <p class="text-gray-500 dark:text-gray-400">Network equipment pages keep this many copies of the equipment's config; saving one more deletes the oldest.</p>
                </div>
                <div class="border-t border-gray-100 pt-4 dark:border-gray-700/60">{{ $this->turnOffAction }}</div>
            @endif
        </section>
    @endif
    <x-filament-actions::modals />
</div>
