<x-layouts::install title="Install TekStacks">
    <x-install.connected />

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Choose where files go</h2>
    <p class="mt-1 text-sm">Uploaded files, documentation attachments, logos and exports are kept on this server's disk, or in a bucket on any S3 compatible store, such as MinIO, Backblaze B2, Wasabi or Amazon S3.</p>

    @isset($localError)
        <div role="alert" class="mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $localError }}</div>
    @endisset

    <form method="POST" action="/install/storage/local" class="mt-4">
        @csrf
        <x-button>Keep files on this server</x-button>
    </form>

    <h3 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Or use an S3 compatible bucket</h3>
    <p class="mt-1 text-sm">TekStacks writes, reads and deletes a test file in the bucket, and saves the settings only when all three work.</p>

    <form method="POST" action="/install/storage" class="mt-4 space-y-4">
        @csrf
        <x-field label="Endpoint" name="endpoint" type="url" :value="$values['endpoint'] ?? ''" autocomplete="off" placeholder="https://minio.example.lan:9000" hint="The store's address. Leave it empty for Amazon S3." />
        <x-field label="Region" name="region" :value="$values['region'] ?? 'us-east-1'" autocomplete="off" required hint="Most S3 compatible stores accept us-east-1." />
        <x-field label="Bucket" name="bucket" :value="$values['bucket'] ?? ''" autocomplete="off" required />
        <x-field label="Access key" name="key" :value="$values['key'] ?? ''" autocomplete="off" required />
        <x-field label="Secret key" name="secret" type="password" autocomplete="new-password" required />
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="path_style" value="1" class="form-checkbox" @checked(($values['path_style'] ?? '1') === '1')>
            <span>Path style addresses (the bucket in the path, not the host name). MinIO and most self-hosted stores need it.</span>
        </label>
        @isset($bucketError)
            <div role="alert" class="rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $bucketError }}</div>
        @endisset
        <x-button>Test and connect the bucket</x-button>
    </form>
</x-layouts::install>
