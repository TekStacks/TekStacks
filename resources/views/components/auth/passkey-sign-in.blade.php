@props(['optionsRoute', 'signInRoute'])
{{-- Passkeys belong to tekstacks.com, so a company's own domain links to its tekstacks.com address. --}}
@php
    $passkeys = app(\App\Auth\Passkeys::class);
    $tenant = request()->getHost() === config('tenancy.admin_domain') ? null : app(\App\Tenancy\Tenancy::class)->tenant();
    $handoff = $tenant && request()->query('passkey') === 'handoff' ? $tenant->handoffHost(request()->query('to')) : null;
@endphp
<div class="mt-6 border-t border-gray-200 pt-6 dark:border-gray-700/60">
    @if ($passkeys->availableOn(request()->getHost()))
        <div x-data="passkeySignIn({ optionsUrl: @js(route($optionsRoute)), signInUrl: @js(route($signInRoute)), messages: { failed: 'That passkey could not be used. Try again, or sign in with your password.' }, handoff: @js($handoff), bind: @js($handoff ? (string) request()->query('bind') : null) })">
            <template x-if="supported">
                <button type="button" x-on:click="signIn" x-bind:disabled="busy"
                        class="btn w-full border-gray-200 bg-white text-gray-800 hover:border-gray-300 disabled:opacity-60 dark:border-gray-700/60 dark:bg-gray-800 dark:text-gray-300">
                    <x-filament::icon icon="heroicon-o-finger-print" class="mr-2 h-5 w-5" />
                    <span x-text="busy ? 'Waiting for your passkey' : 'Sign in with a passkey'">Sign in with a passkey</span>
                </button>
            </template>
            <p x-show="error" x-text="error" x-cloak class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
            @if ($handoff)
                <p class="mt-2 text-center text-xs text-gray-500">After your passkey you go back to {{ $handoff }}, signed in.</p>
            @endif
        </div>
    @elseif (Route::has('login.passkey.handoff'))
        <a href="{{ route('login.passkey.handoff') }}"
           class="btn w-full border-gray-200 bg-white text-gray-800 hover:border-gray-300 dark:border-gray-700/60 dark:bg-gray-800 dark:text-gray-300">
            <x-filament::icon icon="heroicon-o-finger-print" class="mr-2 h-5 w-5" />
            Sign in with a passkey
        </a>
        <p class="mt-2 text-center text-xs text-gray-500">Your passkey opens at {{ $tenant->subdomainHost() }}, then brings you back here signed in.</p>
    @endif
</div>
