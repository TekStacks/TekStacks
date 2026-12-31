<div class="space-y-6">
    <x-heading title="API tokens">
        <p>A token lets an integration or a script use the TekStacks API: an RMM syncing equipment, a report pulling employees. Make one for each, with only the permissions it needs{{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? ', for all clients or one' : '' }}.</p>
        <p>The token is shown once when it is made. Anything holding it acts with its permissions, recorded in the activity log under its name. Rotate it to give it a new secret, with the old one working a while longer so nothing breaks while you switch. Revoke it the moment it is not needed or may have leaked; every Admin is {{ $mailOff ? 'told in their Inbox' : 'emailed' }} when a token is made, rotated or revoked.</p>
    </x-heading>

    @if ($newToken)
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800" x-data="{ copied: false }">
            <x-heading :level="2" :title="'Copy the token for '.$newTokenName" flush />
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">This is the only time it is shown. Keep it somewhere safe, such as your integration's secret settings. Send it as <code>Authorization: Bearer</code> followed by the token.</p>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <code class="break-all rounded-lg bg-gray-100 px-3 py-2 font-mono text-sm text-gray-800 dark:bg-gray-900 dark:text-gray-100" x-ref="token">{{ $newToken }}</code>
                <x-filament::button type="button" color="gray" x-on:click="navigator.clipboard.writeText($refs.token.textContent.trim()); copied = true">
                    <span x-show="! copied">Copy</span><span x-show="copied" x-cloak>Copied</span>
                </x-filament::button>
                <x-filament::button type="button" wire:click="dismissToken">Done</x-filament::button>
            </div>
        </section>
    @endif

    @if ($this->needsPasskey())
        @if ($passkeyAddress)
            <p class="rounded-lg bg-amber-500/10 px-4 py-2 text-sm text-amber-900 dark:text-amber-200">Making or rotating a token needs your passkey. Open this page at {{ $passkeyAddress }} to confirm with it.</p>
        @else
            <div x-data="passkeyStepUp($wire, { messages: { failed: 'That passkey could not be used. Try again.' } })"
                 class="flex flex-wrap items-center gap-3 rounded-lg bg-amber-500/10 px-4 py-2 text-sm text-amber-900 dark:text-amber-200">
                <span>Making or rotating a token needs your passkey.</span>
                <x-filament::button type="button" size="sm" color="gray" x-on:click="confirm" x-bind:disabled="busy" x-show="supported">Confirm with your passkey</x-filament::button>
                <span x-show="error" x-text="error" x-cloak class="text-red-600 dark:text-red-400"></span>
            </div>
        @endif
    @endif

    {{ $this->table }}
</div>
