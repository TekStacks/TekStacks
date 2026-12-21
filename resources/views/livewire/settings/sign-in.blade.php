<div class="space-y-6">
    <x-heading title="Sign in">
        <p>The OIDC provider your people can sign in with, such as Authentik or Keycloak. Register TekStacks as an app at your provider, then enter its issuer URL, client ID and client secret here.</p>
        <p>The secret is stored encrypted and never shown again; leave it blank to keep it. Test reads the issuer's discovery document and reports what it found.</p>
        <p>New people from your allowed email domains get an account with the role you choose the first time they sign in. Anyone else is refused until an Admin invites them.</p>
        <p>You can make the provider the only way in, once a Test has passed and you have signed in with it yourself.</p>
    </x-heading>

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex justify-end gap-2">
            <x-filament::button type="button" color="gray" wire:click="testIssuer" wire:loading.attr="disabled">Test</x-filament::button>
            <x-filament::button type="submit" wire:loading.attr="disabled">Save</x-filament::button>
        </div>
    </form>

    @if ($settings)
        <x-filament::section :heading="'Only allow sign in with '.$label">
            @if ($settings->only_way_in)
                <p class="text-sm text-gray-600 dark:text-gray-400">Only {{ $label }} signs in to {{ app(\App\Tenancy\Tenancy::class)->tenant()->name }}. Passwords, passkeys, emailed codes and authenticator apps are turned off for everyone. If {{ $label }} stops working, someone with access to the server turns this off.</p>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-400">Turn off passwords, passkeys, emailed codes and authenticator apps, so everyone signs in with {{ $label }}. First test the saved provider, then sign out and sign in with {{ $label }} yourself.</p>
                <ul class="mt-3 space-y-1 text-sm text-gray-800 dark:text-gray-100">
                    <li>{{ $settings->tested_at ? 'Test passed '.$settings->tested_at->local()->format('M j, Y g:i A').'.' : 'Not tested since the provider was last changed.' }}</li>
                    <li>{{ $signedInAfterTest ? "You signed in with {$label} after the Test." : "Sign in with {$label} after the Test." }}</li>
                </ul>
            @endif
            <div class="mt-4">
                {{ $this->onlyWayInAction }}
                {{ $this->allowLocalAction }}
            </div>
        </x-filament::section>

        <x-filament::section heading="Debug">
            @if ($settings->debug)
                <p class="text-sm text-gray-600 dark:text-gray-400">Debug is on. The next sign in with {{ $label }} is recorded here, then debug turns itself off. Sign in with {{ $label }} in a private window, then reload this page.</p>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-400">Debug is off. Turn it on to see what {{ $label }} sends for the next sign in and why TekStacks lets that person in or not.</p>
            @endif
            @if ($attempt)
                <dl class="mt-4 space-y-3 text-sm">
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">Last sign in recorded</dt>
                        <dd class="text-gray-800 dark:text-gray-100">{{ \Illuminate\Support\Carbon::createFromTimestamp($attempt['at'])->local()->format('M j, Y g:i:s A') }}, kept until {{ \Illuminate\Support\Carbon::createFromTimestamp($attempt['at'] + \App\Auth\Oidc\OidcDebug::TTL_SECONDS)->local()->format('g:i:s A') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">Shown to the person</dt>
                        <dd class="text-gray-800 dark:text-gray-100">{{ $attempt['outcome'] }}</dd>
                    </div>
                    @if ($attempt['reason'])
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Refused at</dt>
                            <dd class="font-mono text-gray-800 dark:text-gray-100">{{ $attempt['reason'] }}</dd>
                        </div>
                    @endif
                    @if ($attempt['verdict'])
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Email</dt>
                            <dd class="text-gray-800 dark:text-gray-100">{{ $attempt['verdict'] }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">Claims from {{ $label }}</dt>
                        @if ($attempt['claims'] === null)
                            <dd class="text-gray-800 dark:text-gray-100">None kept: the sign in stopped before TekStacks had a token that passed its checks.</dd>
                        @else
                            <dd>
                                <dl class="mt-1 divide-y divide-gray-100 font-mono text-xs dark:divide-gray-700/60">
                                    @foreach ($attempt['claims'] as $claim => $value)
                                        <div class="flex flex-col gap-x-4 py-1.5 sm:flex-row">
                                            <dt class="shrink-0 text-gray-500 sm:w-64 dark:text-gray-400">{{ $claim }}</dt>
                                            <dd class="break-all text-gray-800 dark:text-gray-100">{{ is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </dd>
                        @endif
                    </div>
                </dl>
            @endif
            <div class="mt-4">
                {{ $this->debugOnAction }}
                {{ $this->debugOffAction }}
            </div>
        </x-filament::section>
    @endif

    <x-filament-actions::modals />
</div>
