<div class="space-y-4 text-sm">
    <p class="text-gray-500 dark:text-gray-400">{{ $secret->kindLabel() }}@if ($secret->expires_on) · expires {{ $secret->expires_on->toFormattedDateString() }}@endif</p>
    @if ($canSee)
        @if ($secret->username)<p><span class="text-gray-500 dark:text-gray-400">Username</span> <code class="ml-1">{{ $secret->username }}</code></p>@endif
        @foreach ($secret->parts() as $part => $label)
            <x-vault.part :secret="$secret->public_id" :part="$part" :label="$label" :multiline="in_array($secret->kind, ['key_pair', 'certificate', 'note'], true) && $part === 'value'" />
        @endforeach
        @if ($secret->public_part)
            <div>
                <p class="text-gray-500 dark:text-gray-400">{{ $secret->publicPartLabel() }}</p>
                <pre class="mt-1 max-h-48 overflow-auto whitespace-pre-wrap break-all rounded bg-gray-100 p-2 font-mono text-xs dark:bg-gray-900">{{ $secret->public_part }}</pre>
            </div>
        @endif
        @if ($secret->note)<p class="whitespace-pre-line text-gray-600 dark:text-gray-400">{{ $secret->note }}</p>@endif
    @else
        <p class="text-gray-500">Your role cannot see secrets.</p>
    @endif

    <div>
        <p class="font-semibold text-gray-800 dark:text-gray-100">Used on</p>
        @forelse ($secret->links as $link)
            @if ($link->linkable)
                <p>{{ \App\Vault\Holders::kind($link->linkable) }}:
                    @if ($url = \App\Vault\Holders::url($link->linkable))<a class="underline" href="{{ $url }}">{{ \App\Vault\Holders::name($link->linkable) }}</a>@else{{ \App\Vault\Holders::name($link->linkable) }}@endif
                </p>
            @endif
        @empty
            <p class="text-gray-500">The company, not one record.</p>
        @endforelse
    </div>

    @if ($canSee && $secret->versions->isNotEmpty())
        <div>
            <p class="font-semibold text-gray-800 dark:text-gray-100">Earlier values</p>
            <ul class="mt-2 space-y-3">
                @foreach ($secret->versions as $version)
                    <li class="space-y-1" wire:key="version-{{ $version->public_id }}">
                        <p class="text-gray-500 dark:text-gray-400">Replaced {{ $version->created_at->local()->toDayDateTimeString() }}</p>
                        <x-vault.part :secret="$secret->public_id" part="value" :label="$secret->parts()['value']" :version="$version->public_id" :multiline="in_array($secret->kind, ['key_pair', 'certificate', 'note'], true)" />
                        @if ($canManage)
                            <div x-data="{ asking: false }">
                                <button type="button" x-show="! asking" x-on:click="asking = true" class="text-blue-600 hover:underline dark:text-blue-400">Put this value back</button>
                                <span x-show="asking" x-cloak class="flex flex-wrap items-center gap-2">
                                    <span>The current value becomes an earlier one.</span>
                                    <button type="button" wire:click="restoreVersion(@js($secret->public_id), @js($version->public_id))" class="font-medium text-blue-600 hover:underline">Put it back</button>
                                    <button type="button" x-on:click="asking = false" class="text-gray-500 hover:underline">Cancel</button>
                                </span>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
