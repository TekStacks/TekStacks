<x-layouts::app title="Confirm it is you">
    @if ($pending->step === \App\Auth\SignIn\SecondStep::Passkey)
        <x-auth-card title="Confirm it is you" subtitle="Use your passkey to finish signing in.">
            <div x-data="passkeySignIn({ optionsUrl: @js(route($routes->verify.'.passkey.options')), signInUrl: @js(route($routes->verify.'.passkey')), messages: { failed: 'That passkey could not be used. Try again, or start over.' } })">
                <x-button type="button" x-on:click="signIn" x-bind:disabled="busy">
                    <span x-text="busy ? 'Waiting for your passkey' : 'Use my passkey'">Use my passkey</span>
                </x-button>
                <p x-show="error" x-text="error" x-cloak class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
            </div>
            <div class="mt-4 text-sm">
                <a href="{{ route($routes->login) }}" class="font-medium text-blue-500 hover:text-blue-600">Start over</a>
            </div>
        </x-auth-card>
    @else
    <x-auth-card title="Confirm it is you"
        :subtitle="$sentTo ? 'We emailed a code to '.$sentTo.'. Enter it below to finish signing in. The code expires in ten minutes.' : 'Enter the six digit code from your authenticator app. If you cannot use the app, enter one of your recovery codes instead.'">
        {{-- Submits once: the sixth digit submits on its own, and a later Enter or click must not
             send it again, because the first submit rotates the session token (a second one is a 419). --}}
        <form method="POST" action="{{ route($routes->verify) }}" class="space-y-4" x-data="{ sent: false }"
              x-on:submit="if (sent) { $event.preventDefault(); return; } sent = true">
            @csrf
            <x-field label="Code" name="code" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" autofocus required
                :inputmode="$sentTo ? 'numeric' : null"
                x-on:input="if (! sent && /^\d{6}$/.test($event.target.value.replace(/\s/g, ''))) { $el.form.requestSubmit(); }" />
            <x-button x-bind:disabled="sent">Sign in</x-button>
        </form>

        <div class="mt-4 flex items-center justify-between text-sm">
            <a href="{{ route($routes->login) }}" class="font-medium text-blue-500 hover:text-blue-600">Start over</a>
            @if ($sentTo)
                <form method="POST" action="{{ route($routes->resend) }}">
                    @csrf
                    <button class="font-medium text-blue-500 hover:text-blue-600">Did not get it? Send a new code</button>
                </form>
            @endif
        </div>
    </x-auth-card>
    @endif
</x-layouts::app>
