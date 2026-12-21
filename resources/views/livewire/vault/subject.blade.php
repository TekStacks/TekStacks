<div>
    @if ($on)
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">Secrets</h2>
                <div class="flex gap-2">
                    {{ $this->linkSecretAction }} {{ $this->addSecretAction }}
                    @if ($this->sealsInBrowser() && auth()->user()->can('secrets.manage'))
                        <x-filament::button type="button" color="gray" size="sm" x-on:click="$dispatch('vault-secret-form', {})">Add a secret</x-filament::button>
                    @endif
                </div>
            </div>
            @if ($modeView = $this->vaultView('subject'))
                @include($modeView)
            @endif
            @if ($secrets->isEmpty())
                <p class="mt-4 text-sm text-gray-500">No secrets here.</p>
            @else
                <ul class="mt-4 divide-y divide-gray-100 dark:divide-gray-700/60">
                    @foreach ($secrets as $secret)
                        <li class="space-y-2 py-3" wire:key="secret-{{ $secret->public_id }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm">
                                    <span class="font-medium text-gray-800 dark:text-gray-100">{{ $secret->label }}</span>
                                    <span class="text-gray-500">· {{ $secret->kindLabel() }}@if ($secret->links_count > 1) · on {{ $secret->links_count }} records @endif</span>
                                </p>
                                <span class="flex gap-3">
                                    {{ ($this->editSecretAction)(['secret' => $secret->public_id]) }}
                                    @if ($this->sealsInBrowser() && auth()->user()->can('secrets.manage'))
                                        <button type="button" class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400"
                                                x-on:click="$dispatch('vault-secret-form', { secret: @js($secret->public_id), fields: @js(\App\Vault\SecretForm::fill($secret)) })">Edit</button>
                                    @endif
                                    {{ ($this->unlinkSecretAction)(['secret' => $secret->public_id]) }}
                                </span>
                            </div>
                            @if ($canSee)
                                @if ($secret->username)<p class="text-sm"><span class="text-gray-500 dark:text-gray-400">Username</span> <code class="ml-1">{{ $secret->username }}</code></p>@endif
                                @foreach ($secret->parts() as $part => $label)
                                    <x-vault.part :secret="$secret->public_id" :part="$part" :label="$label" :multiline="in_array($secret->kind, ['key_pair', 'certificate', 'note'], true) && $part === 'value'" />
                                @endforeach
                                @if ($secret->public_part)
                                    <details class="text-sm"><summary class="cursor-pointer text-gray-500 dark:text-gray-400">{{ $secret->publicPartLabel() }}</summary>
                                        <pre class="mt-1 max-h-48 overflow-auto whitespace-pre-wrap break-all rounded bg-gray-100 p-2 font-mono text-xs dark:bg-gray-900">{{ $secret->public_part }}</pre>
                                    </details>
                                @endif
                                @if ($secret->expires_on)<p class="text-sm text-gray-500 dark:text-gray-400">Expires {{ $secret->expires_on->toFormattedDateString() }}</p>@endif
                                @if ($secret->note)<p class="whitespace-pre-line text-sm text-gray-600 dark:text-gray-400">{{ $secret->note }}</p>@endif
                            @endif
                        </li>
                    @endforeach
                </ul>
                @unless ($canSee)
                    <p class="mt-3 text-sm text-gray-500">Your role cannot see secrets. Ask an Admin.</p>
                @endunless
            @endif
            <x-vault.confirm :passkeys="$this->passkeysHere()" :password="auth()->user()->password !== null" :address="$this->passkeyAddress()" />
            <x-filament-actions::modals />
        </section>
    @endif
</div>
