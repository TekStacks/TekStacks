<x-layouts::install title="TekStacks is restored">
    <div class="rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">{{ $company ?? 'Your company' }} is restored from the backup. The installer is closed.</div>

    <p class="mt-4 text-sm">Sign in with your existing account. Sign in sessions are not in a backup, so everyone signs in again.</p>

    @foreach ($notes as $note)
        <div role="alert" class="mt-4 rounded-lg bg-yellow-500/10 px-3 py-2 text-sm text-yellow-700 dark:text-yellow-400">{{ $note }}</div>
    @endforeach

    <p class="mt-4 text-sm">On a server you set up yourself, keep the queue worker, the scheduler and Reverb running, as <a class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ \App\Support\HelpSite::url('self-hosting/bare-metal.html#keep-tekstacks-running') }}">the self-hosting guide</a> shows.</p>

    <a href="{{ $signIn }}" class="btn mt-6 w-full bg-gray-900 text-gray-100 hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-800 dark:hover:bg-white">Sign in</a>
</x-layouts::install>
