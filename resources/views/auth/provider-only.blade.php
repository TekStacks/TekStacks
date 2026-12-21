@php($error = \App\Support\ServerMessage::unwrap(request('sign_in_error')) ?: $errors->first('email'))
<x-layouts::app title="Sign in">
    <x-auth-card :title="'Sign in to '.app(\App\Tenancy\Tenancy::class)->tenant()->name" :subtitle="$provider->subtitle()">
        @if ($error)
            <p class="mb-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $error }}</p>
        @endif
        {{-- No redirect, so Trouble signing in? stays in view. --}}
        {{ $provider->button() }}
        @if ($provider->recoveryRoute())
            <a href="{{ route($provider->recoveryRoute()) }}" class="mt-4 block text-center text-sm font-medium text-blue-500 hover:text-blue-600">Trouble signing in?</a>
        @endif
    </x-auth-card>
</x-layouts::app>
