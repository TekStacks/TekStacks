<div class="space-y-4">
    <x-heading title="Vault">
        <p>Passwords, tokens, keys and certificates kept on the equipment, software, services and circuits they belong to, encrypted. Showing one needs See secrets and a recent check that it is you, and every time one is shown is recorded.</p>
        <p>This is not a password manager: keep people's own logins to websites and online services in one.</p>
    </x-heading>

    @if ($exportKey)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-500/40 dark:bg-amber-500/10" x-data="{ copied: false }">
            <p class="font-semibold text-gray-800 dark:text-gray-100">The export's key, shown only now</p>
            <p class="mt-1 text-gray-700 dark:text-gray-300">Open the ZIP with 7-Zip on Windows, or Keka or 7z on a Mac, and enter this key. Save it in your password manager.</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <code class="rounded bg-white px-2 py-1 font-mono text-gray-800 dark:bg-gray-900 dark:text-gray-100">{{ $exportKey }}</code>
                <button type="button" class="font-medium text-blue-600 hover:underline" x-on:click="navigator.clipboard.writeText(@js($exportKey)); copied = true" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
                <button type="button" class="text-gray-500 hover:underline" wire:click="forgetExportKey">I saved it</button>
            </div>
        </div>
    @endif

    @if ($on && ($modeView = $this->vaultView('index')))
        @include($modeView)
    @endif
    @if ($on)
        {{ $this->table }}
    @else
        <div class="max-w-2xl rounded-xl bg-white p-6 text-sm text-gray-600 shadow-xs dark:bg-gray-800 dark:text-gray-400">
            The Vault is off. An Admin turns it on in Vault settings, under Administration.
        </div>
    @endif

    <x-vault.confirm :passkeys="$this->passkeysHere()" :password="auth()->user()->password !== null" :address="$this->passkeyAddress()" />
</div>
