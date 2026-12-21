<x-layouts::app title="Sign in">
    <x-auth-card :title="'Sign in to '.app(\App\Tenancy\Tenancy::class)->tenant()->name">
        {{-- A sign in provider that could not sign someone in sends them back with ?sign_in_error=. --}}
        @if ($providerError = \App\Support\ServerMessage::unwrap(request('sign_in_error')))
            <p class="mb-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $providerError }}</p>
        @endif
        @if ($providers = app(\App\Auth\SignIn\SignInProviders::class)->offeredTo(app(\App\Tenancy\Tenancy::class)->tenant()))
            <div class="space-y-3">
                @foreach ($providers as $provider)
                    {{ $provider->button() }}
                @endforeach
            </div>
            <div class="my-5 flex items-center gap-3 text-xs text-gray-500"><span class="h-px flex-1 bg-gray-200 dark:bg-gray-700"></span>or with your email<span class="h-px flex-1 bg-gray-200 dark:bg-gray-700"></span></div>
        @endif
        <form method="POST" action="{{ route('login') }}" class="space-y-4">
            @csrf
            <x-field label="Email" name="email" type="email" :value="old('email')" autocomplete="username webauthn" required autofocus />
            <x-field label="Password" name="password" type="password" autocomplete="current-password" required />
            <x-button>Sign in</x-button>
            @if (\App\Mail\MailSwitch::off() && app(\App\Auth\ResetCommandHint::class)->shown())
                {{-- The trigger needs an Alpine scope for its click to bind. --}}
                <div x-data>
                    <x-filament::modal id="forgot-password" heading="Reset your password" width="md">
                        <x-slot name="trigger" class="justify-center">
                            <p class="text-center text-sm"><button type="button" class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400">Forgot your password?</button></p>
                        </x-slot>
                        <x-auth.reset-command>This TekStacks sends no email, so whoever runs its server sets a new password by running:</x-auth.reset-command>
                    </x-filament::modal>
                </div>
            @else
                <p class="text-center text-sm"><a class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ route('password.request') }}">Forgot your password?</a></p>
            @endif
        </form>
        <x-auth.passkey-sign-in options-route="login.passkey.options" sign-in-route="login.passkey" />
    </x-auth-card>
</x-layouts::app>
