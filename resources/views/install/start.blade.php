@php
    $steps = app(App\Install\InstallSteps::class);
    $connected = $steps->databaseDone();
@endphp
<x-layouts::install title="Install TekStacks">
    @if ($connected)
        <x-install.connected :redis="$steps->redisDone()" />
    @else
        <div class="rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">The installer is unlocked in this browser.</div>
    @endif

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Start fresh, or bring back a backup or an export</h2>
    <p class="mt-1 text-sm">{{ $connected ? 'Whichever you choose, TekStacks uses the database this server already set up.' : 'Whichever you choose, you connect your database first.' }}</p>

    <form method="POST" action="/install/start" class="mt-4 space-y-3">
        @csrf
        <button type="submit" name="path" value="new" class="btn w-full bg-gray-900 text-gray-100 hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-800 dark:hover:bg-white">New install</button>
        <p class="text-sm">Set up a new company and its first admin.</p>
        <button type="submit" name="path" value="restore" class="btn w-full border-gray-200 bg-white text-gray-800 hover:border-gray-300 dark:border-gray-700/60 dark:bg-gray-800 dark:text-gray-300 dark:hover:border-gray-600">Restore a backup</button>
        <p class="text-sm">Upload an archive made by <code>php artisan tekstacks:backup</code>. Everyone signs in with their existing account afterwards.</p>
        <button type="submit" name="path" value="import" class="btn w-full border-gray-200 bg-white text-gray-800 hover:border-gray-300 dark:border-gray-700/60 dark:bg-gray-800 dark:text-gray-300 dark:hover:border-gray-600">Start from a TekStacks export</button>
        <p class="text-sm">Upload the zip from <strong>Administration</strong>, <strong>Data export</strong> in TekStacks Cloud or another TekStacks. It becomes this install's company, with you as its first admin.</p>
    </form>
</x-layouts::install>
