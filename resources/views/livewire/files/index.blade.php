<div>
    <x-heading title="Files">
        <p>Scripts, configs and exports for this client, and snippets: text written here and shared like a GitHub gist.</p>
        <p>Every save keeps the earlier version. A share link works without signing in until it expires or is revoked.</p>
    </x-heading>
    @php
        $tenant = app(\App\Tenancy\Tenancy::class)->tenant();
        $needsOwn = ! $tenant->hasFeature(\App\Features\Feature::PlatformFiles) && app(\App\Files\FileStorage::class)->target($tenant) === \App\Files\FileStorage::PLATFORM;
    @endphp
    @if ($needsOwn)
        <div class="mb-4 rounded-lg bg-blue-50 p-4 text-sm text-blue-800 dark:bg-blue-500/10 dark:text-blue-200">
            Uploaded files go to your own storage on your plan: Amazon S3, Cloudflare R2, Backblaze B2, Wasabi or any S3 compatible bucket.
            @can('settings.manage')<a href="{{ route('storage.settings') }}" class="font-medium underline">Connect your storage</a>.@else Ask an admin to connect it under Administration, Storage.@endcan
            Snippets work without it.
        </div>
    @elseif (auth()->user()->can('files.manage') && ! app(\App\Tenancy\Tenancy::class)->viewingAllOrganizations())
        <div class="mb-4 flex justify-end"><x-files.chunked-upload /></div>
    @endif
    {{ $this->table }}
</div>
