<div class="space-y-6">
    <x-heading title="Storage">
        <p>Keep uploaded files in your own S3 compatible bucket: Amazon S3, Cloudflare R2, Backblaze B2, Wasabi or anything else that speaks S3. Files there do not count against your plan's storage, and the largest file limit does not apply.</p>
        <p>The bucket stays private: TekStacks checks who is asking before it hands out any file. Files uploaded before you connect stay where they are. Documentation attachments stay in TekStacks storage.@if (app(\App\Tenancy\Tenancy::class)->tenant()->managesClients()) One bucket serves the whole company: every client's files go to it, not to a bucket of the client's.@endif</p>
    </x-heading>

    @if ($connection)
        <div @class(['flex flex-wrap items-center justify-between gap-4 rounded-xl p-4', 'border border-green-200 bg-green-50 dark:border-green-500/30 dark:bg-green-500/10' => $connection->is_enabled, 'border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800' => ! $connection->is_enabled])>
            <div class="text-sm">
                <p class="font-semibold text-gray-800 dark:text-gray-100">{{ \App\Files\StorageProviders::name($connection->provider) }}: {{ $connection->bucket }}{{ $connection->prefix ? '/'.trim($connection->prefix, '/') : '' }}</p>
                <p>Checked {{ $connection->verified_at?->local()->toFormattedDateString() }} · {{ $connection->is_enabled ? 'new uploads go here' : 'new uploads go to TekStacks storage' }} · {{ trans_choice(':count file version|:count file versions', $inBucket) }} stored here</p>
            </div>
            <div class="flex gap-2">
                <x-filament::button type="button" wire:click="toggle" color="gray">{{ $connection->is_enabled ? 'Stop using for new uploads' : 'Use for new uploads' }}</x-filament::button>
                {{ $this->removeAction }}
            </div>
        </div>
    @endif

    @if (! $provider)
        <section>
            <x-heading :level="2" :title="$connection ? 'Move to another service' : 'Choose your storage service'" />
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($providers as $key => $option)
                    <button type="button" wire:click="choose('{{ $key }}')" @class(['rounded-xl border bg-white p-4 text-left shadow-xs transition hover:border-blue-400 focus-visible:outline-2 focus-visible:outline-blue-500 dark:bg-gray-800', 'border-blue-500' => $connection?->provider === $key, 'border-gray-200 dark:border-gray-700' => $connection?->provider !== $key])>
                        <span class="block font-semibold text-gray-800 dark:text-gray-100">{{ $option['name'] }}</span>
                        <span class="mt-1 block text-sm text-gray-500 dark:text-gray-400">{{ $option['blurb'] }}</span>
                    </button>
                @endforeach
            </div>
        </section>
    @else
        <button type="button" wire:click="choose(null)" class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">&larr; All storage services</button>
        <form wire:submit="save" class="space-y-6">
            {{ $this->form }}
            <div class="flex justify-end">
                <x-filament::button wire:loading.attr="disabled" type="submit">Check and save</x-filament::button>
            </div>
        </form>
        <details wire:ignore.self class="group rounded-xl border border-gray-200 bg-white p-4 text-sm dark:border-gray-700 dark:bg-gray-800">
            <summary class="cursor-pointer font-semibold text-gray-800 marker:text-gray-400 dark:text-gray-100">Need help setting up?</summary>
            <ol class="mt-3 list-decimal space-y-2 pl-5 text-gray-600 dark:text-gray-300">
                @foreach (\App\Files\StorageProviders::guide($provider) as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
            @if ($policy = \App\Files\StorageProviders::policy($provider, $data['bucket'] ?? null))
                <p class="mt-4 text-gray-600 dark:text-gray-300">An access policy for {{ filled($data['bucket'] ?? null) ? 'this bucket' : 'the bucket (it fills in as you type the name)' }}:</p>
                <pre class="mt-2 overflow-x-auto rounded-lg bg-gray-50 p-3 text-xs text-gray-700 dark:bg-gray-900 dark:text-gray-300"><code>{{ $policy }}</code></pre>
            @endif
            <p class="mt-4 text-gray-500 dark:text-gray-400">Clicking "Check and save" writes, reads and deletes a small test file, so a mistake shows up before anything is saved. Screens on each service change from time to time; if a step reads differently, look for the closest match.</p>
        </details>
    @endif

    <x-filament-actions::modals />
</div>
