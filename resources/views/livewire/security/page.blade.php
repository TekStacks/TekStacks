@php
    $card = 'rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800';
    $flash = 'mt-3 text-sm text-green-600 dark:text-green-400';
@endphp

<div class="max-w-3xl space-y-6">
    <x-heading title="Security">
        @if ($onlyWayIn)
            <p>Your name and how you sign in. This company signs in with {{ $onlyWayIn->label() }} only, so {{ $onlyWayIn->label() }} and its own security, such as multi factor authentication, protect your sign in.</p>
            <p>{{ $mailOff ? 'Every change here is noted in your Inbox.' : 'You are emailed about every change here.' }}</p>
        @elseif ($introduction)
            @foreach ($introduction as $paragraph)<p>{{ $paragraph }}</p>@endforeach
        @elseif ($mailOff)
            <p>Your name, your password, and how you sign in. This install sends no email, so a password alone signs you in until you add an authenticator app or a passkey.</p>
            <p>Changing anything here asks for your password first, and every change is noted in your Inbox.</p>
        @else
            <p>Your name, your password, and how you sign in. Signing in with a password also asks for a code: by email, or from an authenticator app once you add one.</p>
            <p>Changing anything here asks for your password first, and you are emailed about every change.</p>
        @endif
    </x-heading>

    {{-- With the install's mail off, a password alone signs in until one of these is added. --}}
    @if ($mailOff && ! $onlyWayIn && ! $twoFactorOn && $passkeys->isEmpty())
        <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 dark:border-blue-500/30 dark:bg-blue-500/10">
            <p class="font-semibold text-gray-800 dark:text-gray-100">Add an authenticator app or a passkey</p>
            <p class="text-sm text-gray-600 dark:text-gray-400">Your password alone signs you in, because this install sends no email. Add an authenticator app or a passkey below, and signing in asks for it too.</p>
        </div>
    @endif

    <section class="{{ $card }}">
        <x-heading :level="2" title="Profile" />
        <form wire:submit="saveName" class="space-y-4">
            <x-field label="Name" name="name" wire:model="name" required />
            <x-filament::button type="submit">Save</x-filament::button>
            @if (session('profile'))<p class="{{ $flash }}">{{ session('profile') }}</p>@endif
        </form>

        <div class="mt-6 space-y-3 border-t border-gray-100 pt-4 text-sm dark:border-gray-700/60">
            <div><span class="text-gray-500">Email</span> <span class="ml-2 font-medium text-gray-800 dark:text-gray-100">{{ $account->email }}</span></div>
            {{-- Changing your own email: a code to the new address proves it. Company accounts only. --}}
            @if (method_exists($this, 'confirmEmailChange'))
                @if ($account->pending_email_by && $account->pending_email && $account->pending_email_expires_at?->isFuture())
                    <div class="space-y-2">
                        <p>{{ $account->pending_email_by === 'support' ? 'TekStacks support' : 'An administrator' }} asked to change your email to <span class="font-medium">{{ $account->pending_email }}</span>. It changes only when that address confirms the link sent to it.</p>
                        <button type="button" wire:click="cancelEmailChange" class="font-medium text-blue-500 hover:text-blue-600">Cancel this change</button>
                    </div>
                @elseif ($onlyWayIn)
                    <p class="text-gray-600 dark:text-gray-400">Your email comes from {{ $onlyWayIn->label() }}. Change it there, and it changes here the next time you sign in.</p>
                @elseif ($account->pending_email && $account->pending_email_expires_at?->isFuture())
                    <form wire:submit="confirmEmailChange" class="space-y-3">
                        <p>Enter the code we sent to <span class="font-medium">{{ $account->pending_email }}</span> to make it your email.</p>
                        <x-field label="Code" name="emailCode" wire:model="emailCode" inputmode="numeric" autocomplete="one-time-code" required />
                        <div class="flex items-center gap-3">
                            <x-filament::button type="submit">Confirm</x-filament::button>
                            <button type="button" wire:click="cancelEmailChange" class="font-medium text-blue-500 hover:text-blue-600">Cancel</button>
                        </div>
                    </form>
                @else
                    <form wire:submit="guarded('startEmailChange')" class="space-y-3">
                        <x-field label="New email" name="newEmail" type="email" wire:model="newEmail" autocomplete="email" />
                        @if ($mailOff)
                            <p class="text-gray-600 dark:text-gray-400">Your password confirms the change. No code is sent, because this install sends no email.</p>
                        @endif
                        <x-filament::button type="submit" color="gray">Change email</x-filament::button>
                    </form>
                @endif
                @if (session('email_change'))<p class="{{ $flash }}">{{ session('email_change') }}</p>@endif
            @endif
        </div>
    </section>

    @unless ($onlyWayIn)
    <section class="{{ $card }}">
        <x-heading :level="2" title="Password">
            <p>Changing your password signs out every other session.</p>
        </x-heading>
        <form wire:submit="changePassword" class="space-y-4">
            <x-field label="Current password" name="current_password" type="password" wire:model="current_password" autocomplete="current-password" required />
            <x-field label="New password" name="password" type="password" wire:model="password" autocomplete="new-password" required />
            <x-field label="Confirm new password" name="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" required />
            <x-filament::button type="submit">Change password</x-filament::button>
            @if (session('password'))<p class="{{ $flash }}">{{ session('password') }}</p>@endif
        </form>
    </section>
    @endunless

    @if ($authenticatorApp)
    <section class="{{ $card }}">
        <x-heading :level="2" title="Authenticator app">
            <p>An app on your phone, such as Google Authenticator, Microsoft Authenticator or 1Password, makes a new six digit code every 30 seconds. Once it is added, signing in asks for its code{{ $mailOff ? '' : ' instead of emailing one' }}.</p>
        </x-heading>

        @if ($freshCodes)
            <div class="rounded-lg border border-yellow-300 bg-yellow-50 p-4 dark:border-yellow-500/40 dark:bg-yellow-500/10" x-data="{ saved: false }">
                <p class="text-sm font-medium text-gray-800 dark:text-gray-100">Save these recovery codes somewhere safe, such as a password manager. Each one signs you in once if you lose your phone. They will not be shown again.</p>
                <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm text-gray-800 dark:text-gray-100">
                    @foreach ($freshCodes as $recovery)<li>{{ $recovery }}</li>@endforeach
                </ul>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <x-filament::button type="button" x-on:click="window.print()" color="gray">Print</x-filament::button>
                    @php($codesFile = 'data:text/plain;charset=utf-8,'.rawurlencode(config('app.name')." recovery codes for {$account->email}, made ".now()->toDayDateTimeString()."\n\n".implode("\n", $freshCodes)."\n"))
                    <x-filament::button tag="a" color="gray" :href="$codesFile" download="{{ \Illuminate\Support\Str::slug(config('app.name')) }}-recovery-codes.txt">Download .txt</x-filament::button>
                </div>
                <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" x-model="saved" class="rounded"> I have saved these recovery codes in a safe place</label>
                <x-filament::button type="button" x-bind:disabled="! saved" wire:click="hideCodes" class="mt-3">Done, hide these codes</x-filament::button>
            </div>
        @elseif ($twoFactorOn)
            <p class="text-sm text-green-700 dark:text-green-400 font-medium">On. Signing in asks for a code from your app.</p>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ $recoveryLeft }} recovery {{ \Illuminate\Support\Str::plural('code', $recoveryLeft) }} left. Recovery codes are shown only once, when they are made.</p>
            <div class="mt-4 flex flex-wrap gap-3">
                {{ $this->regenerateCodesAction }}
                <x-filament::button type="button" wire:click="guarded('disableTwoFactor')" color="danger" :outlined="true">Turn off</x-filament::button>
            </div>
        @elseif ($secret)
            <p class="text-sm text-gray-600 dark:text-gray-400">Scan this with your authenticator app, or type the setup key into it, then enter the six digit code it shows.</p>
            <div class="mt-4 flex flex-wrap items-start gap-6">
                <div class="rounded-lg bg-white p-2">{!! $qr !!}</div>
                <div class="space-y-3">
                    <p class="text-sm">Setup key <span class="ml-1 select-all font-mono text-gray-800 dark:text-gray-100">{{ $secret }}</span></p>
                    <form wire:submit="confirmSetup" class="space-y-3">
                        <x-field label="Code from your app" name="code" wire:model="code" inputmode="numeric" autocomplete="one-time-code" required />
                        <div class="flex gap-3">
                            <x-filament::button type="submit">Confirm and turn on</x-filament::button>
                            <x-filament::button type="button" wire:click="cancelSetup" color="gray">Cancel</x-filament::button>
                        </div>
                    </form>
                </div>
            </div>
        @else
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $mailOff ? 'Not added yet.' : 'Not added yet. Sign in codes come by email.' }}</p>
            <x-filament::button type="button" wire:click="guarded('startSetup')" class="mt-4">{{ $setupPending ? 'Continue setup' : 'Add an authenticator app' }}</x-filament::button>
        @endif
        @if (session('twoFactor'))<p class="{{ $flash }}">{{ session('twoFactor') }}</p>@endif
    </section>
    @endif

    @unless ($onlyWayIn)
    <section class="{{ $card }}">
        <x-heading :level="2" title="Passkeys">
            <p>A passkey is saved in your password manager, on your phone or computer, or on a security key. Signing in with one needs no password and no code. Add one wherever you sign in from, and remove any you no longer use.</p>
        </x-heading>
        <p class="text-sm text-gray-600 dark:text-gray-400">Sign in with your fingerprint, face, screen lock or a security key instead of a password.</p>

        @if ($passkeys->isEmpty())
            <p class="mt-4 text-sm text-gray-500">You have not added a passkey yet.</p>
        @else
            <ul class="mt-4 divide-y divide-gray-100 dark:divide-gray-700/60">
                @foreach ($passkeys as $passkey)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                        <span>
                            <span class="font-medium text-gray-800 dark:text-gray-100">{{ $passkey->name }}</span>
                            @if ($passkey->authenticator)<span class="text-gray-500"> · {{ $passkey->authenticator }}</span>@endif
                            <span class="block text-gray-500">Added {{ $passkey->created_at->local()->toFormattedDateString() }} · {{ $passkey->last_used_at ? 'last used '.$passkey->last_used_at->diffForHumans() : 'never used' }}</span>
                        </span>
                        {{ ($this->removePasskeyAction)(['passkey' => $passkey->public_id]) }}
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="mt-4" x-data="{ supported: typeof window.PublicKeyCredential === 'function' }">
            @if ($passkeysHere)
                <template x-if="supported">
                    <x-filament::button type="button" wire:click="guarded('startPasskey')">Add a passkey</x-filament::button>
                </template>
                <p x-show="! supported" x-cloak class="text-sm text-gray-500">This browser does not support passkeys. {{ $removingNeedsPasskey ? 'Open this page in a browser that does to add or remove one.' : 'You can still remove passkeys from here.' }}</p>
            @else
                <p class="text-sm text-gray-500">Passkeys belong to {{ config('tenancy.base_domain') }}. Add one at <a class="underline" href="{{ app(\App\Tenancy\Tenancy::class)->tenant()?->subdomainUrl('/security') }}">your {{ config('tenancy.base_domain') }} address</a>.</p>
            @endif
        </div>
        @error('passkey')<p class="mt-3 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
        @if (session('passkey_status'))<p class="{{ $flash }}">{{ session('passkey_status') }}</p>@endif
    </section>
    @endunless

    @if ($addingPasskey && ! $onlyWayIn)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/40 p-4">
            <div class="w-full max-w-sm space-y-4 rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800"
                 x-data="passkeyRegister($wire, { messages: { cancelled: 'The passkey was not created.', failed: 'That passkey could not be added. Please try again.' } })"
                 x-init="prepare()">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Add a passkey</h2>
                <div x-data="{ name: '' }" class="space-y-4">
                    <label class="block text-sm">
                        <span class="font-medium text-gray-700 dark:text-gray-300">Name</span>
                        <input type="text" x-model="name" maxlength="100" class="form-input mt-1 w-full" placeholder="Work laptop, iPhone, YubiKey">
                        <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">Give this passkey a name you will recognize, such as the password manager, phone, computer or security key it is saved in.</span>
                    </label>
                    <p x-show="error" x-text="error" x-cloak class="text-sm text-red-600 dark:text-red-400"></p>
                    <div class="flex justify-end gap-3">
                        <x-filament::button type="button" color="gray" wire:click="cancelPasskey">Cancel</x-filament::button>
                        <x-filament::button type="button" x-on:click="create(name)" x-bind:disabled="busy || ! name.trim()">Create passkey</x-filament::button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($oidc)
        <section class="{{ $card }}">
            <x-heading :level="2" title="Sign in provider">
                <p>Sign in with your {{ $oidc['label'] }} account as well as your current ways.</p>
            </x-heading>
            @if (session('oidc_status'))<p class="mb-3 text-sm text-blue-700 dark:text-blue-300">{{ session('oidc_status') }}</p>@endif
            @if ($oidc['linked'])
                <div class="flex flex-col items-start gap-2 text-sm">
                    <span class="text-gray-700 dark:text-gray-300">@if ($oidc['email'])Linked to <span class="font-medium">{{ $oidc['email'] }}</span>@else Linked.@endif</span>
                    @unless ($oidc['only'])
                        {{ $this->unlinkOidcAction }}
                    @endunless
                </div>
            @elseif ($oidc['elsewhere'])
                <p class="text-sm text-gray-700 dark:text-gray-300">Your account is linked to another sign in provider.</p>
            @else
                <x-filament::button tag="a" :href="route('security.oidc')" color="gray">Link {{ $oidc['label'] }}</x-filament::button>
            @endif
        </section>
    @endif

    @foreach ($sections as $section)
        @livewire($section->component, key('section-'.$section->component))
    @endforeach

    <section class="{{ $card }}">
        <x-heading :level="2" title="Signed in sessions">
            <p>Every browser signed in to your account. Sign out any you do not recognize.</p>
        </x-heading>
        <ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
            @foreach ($sessions as $session)
                <li class="flex items-center justify-between gap-4 py-3 text-sm">
                    <div>
                        <div class="font-medium text-gray-800 dark:text-gray-100">{{ $session['device'] }}</div>
                        <div class="text-gray-500">{{ $session['ip'] }} · {{ $session['current'] ? 'This browser' : 'Active '.$session['active']->diffForHumans() }}</div>
                    </div>
                    @unless ($session['current'])
                        <x-filament::button type="button" wire:click="guarded('signOutSession', '{{ $session['handle'] }}')" color="gray">Sign out</x-filament::button>
                    @endunless
                </li>
            @endforeach
        </ul>
        @if (count($sessions) > 1)
            <x-filament::button type="button" wire:click="guarded('signOutOthers')" color="gray" class="mt-3">Sign out every other session</x-filament::button>
        @endif
        @error('sessions')<p class="mt-2 text-sm text-red-500">{{ $message }}</p>@enderror
        @if (session('sessions'))<p class="{{ $flash }}">{{ session('sessions') }}</p>@endif
    </section>

    @if ($devices !== null)
        <section class="{{ $card }}">
            <x-heading :level="2" title="Known browsers">
                <p>Browsers that have signed in to your account. A sign in from any other browser is {{ $mailOff ? 'noted in your Inbox' : 'emailed to you' }}. Forget a browser you no longer use; its next sign in will be treated as new.</p>
            </x-heading>
            @if ($devices->isEmpty())
                <p class="text-sm text-gray-500">No known browsers yet.</p>
            @else
                <ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
                    @foreach ($devices as $device)
                        <li class="flex items-center justify-between gap-4 py-3 text-sm">
                            <div>
                                <div class="font-medium text-gray-800 dark:text-gray-100">{{ $device->label }}@if ($device->getKey() === $thisDevice) <span class="font-normal text-gray-500">· This browser</span>@endif</div>
                                <div class="text-gray-500">{{ $device->last_ip }} · first seen {{ $device->first_seen_at?->local()->toFormattedDateString() }} · last seen {{ $device->last_seen_at?->diffForHumans() }}</div>
                            </div>
                            <x-filament::button type="button" wire:click="guarded('forgetDevice', '{{ $device->public_id }}')" color="gray">Forget</x-filament::button>
                        </li>
                    @endforeach
                </ul>
            @endif
            @error('devices')<p class="mt-2 text-sm text-red-500">{{ $message }}</p>@enderror
            @if (session('devices'))<p class="{{ $flash }}">{{ session('devices') }}</p>@endif
        </section>
    @endif

    @if ($pendingAction)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/40 p-4">
            <form wire:submit="confirmPassword" class="w-full max-w-sm space-y-4 rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800">
                @if ($signInAgain && $onlyWayIn)
                    <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Sign in again with {{ $onlyWayIn->label() }}</h2>
                    <p class="text-sm text-gray-600 dark:text-gray-400">For your security, signing out a session or forgetting a browser needs a sign in with {{ $onlyWayIn->label() }} in the last 15 minutes. This browser will be signed out first. Afterward, come back here and try again.</p>
                    <div class="flex justify-end gap-3">
                        <x-filament::button type="button" wire:click="cancelConfirm" color="gray">Cancel</x-filament::button>
                        <x-filament::button type="button" wire:click="signInAgain">Sign in again</x-filament::button>
                    </div>
                @elseif ($passkeyOnly)
                    <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Confirm with a passkey</h2>
                    <p class="text-sm text-gray-600 dark:text-gray-400">To change how you sign in, use a passkey you already have. Your password is not enough here.</p>
                    @error('confirmable_password')<p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
                    <div class="flex justify-end"><x-filament::button type="button" wire:click="cancelConfirm" color="gray">Cancel</x-filament::button></div>
                @else
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">Confirm your password</h2>
                <p class="text-sm text-gray-600 dark:text-gray-400">For your security, confirm your password to continue. You will not be asked again for a few hours.</p>
                <x-field label="Password" name="confirmable_password" type="password" wire:model="confirmable_password" autocomplete="current-password" autofocus required />
                <div class="flex justify-end gap-3">
                    <x-filament::button type="button" wire:click="cancelConfirm" color="gray">Cancel</x-filament::button>
                    <x-filament::button type="submit">Confirm</x-filament::button>
                </div>
                @endif
                @if (! $signInAgain && $passkeys->isNotEmpty() && $passkeysHere)
                    <div x-data="passkeyStepUp($wire, { messages: { failed: @js($passkeyOnly ? 'That passkey could not be used. Try again, or cancel.' : 'That passkey could not be used. Confirm with your password instead.') } })" @unless ($passkeyOnly) x-show="supported" @endunless class="border-t border-gray-100 pt-4 dark:border-gray-700/60">
                        <div x-show="supported">
                            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $passkeyOnly ? 'Use one of your passkeys.' : 'Or confirm with one of your passkeys.' }}</p>
                            <x-filament::button type="button" color="gray" class="mt-2" x-on:click="confirm" x-bind:disabled="busy">Use a passkey</x-filament::button>
                            <p x-show="error" x-text="error" x-cloak class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
                        </div>
                        @if ($passkeyOnly)
                            <p x-show="! supported" x-cloak class="text-sm text-gray-600 dark:text-gray-400">This browser cannot use passkeys. Open this page in a browser that does.</p>
                        @endif
                    </div>
                @endif
            </form>
        </div>
    @endif

    <x-filament-actions::modals />
</div>
