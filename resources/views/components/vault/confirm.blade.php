@props(['passkeys' => false, 'password' => true, 'address' => null])
<div x-data="vaultConfirm($wire, { passkeys: @js($passkeys) })" x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/40 p-4" x-on:keydown.escape.window="close()">
    {{-- Its own focus trap pauses an open Filament modal's, which otherwise keeps the keyboard in the modal
         beneath. --}}
    <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl dark:bg-gray-800" x-on:click.outside="close()" x-trap="open">
        <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Confirm it is you</h2>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Secrets show only after a recent check. It lasts 15 minutes.</p>
        @if ($password)
            <form class="mt-4 space-y-3" x-on:submit.prevent="withPassword()">
                <label class="block text-sm font-medium text-gray-800 dark:text-gray-100" for="vault-confirm-password">Your password</label>
                <input id="vault-confirm-password" type="password" x-model="password" autocomplete="current-password" class="form-input w-full">
                <x-filament::button type="submit" x-bind:disabled="busy">Confirm</x-filament::button>
            </form>
        @endif
        <div class="mt-4" x-show="passkeys">
            <x-filament::button type="button" color="gray" x-on:click="withPasskey()" x-bind:disabled="busy">{{ $password ? 'Use a passkey instead' : 'Confirm with a passkey' }}</x-filament::button>
        </div>
        @if ($address)
            <p class="mt-4 text-sm text-gray-700 dark:text-gray-300">Your passkey works at your TekStacks address. Open <a class="font-medium text-blue-600 underline" href="https://{{ $address }}">{{ $address }}</a> to confirm it is you.</p>
        @endif
        <p class="mt-3 text-sm text-red-600 dark:text-red-400" x-show="error" x-text="error"></p>
        <button type="button" class="mt-4 text-sm text-gray-500 hover:underline" x-on:click="close()">Cancel</button>
    </div>
</div>
