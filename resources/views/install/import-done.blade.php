<x-layouts::install title="TekStacks is installed">
    <div class="rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">{{ $company }} is set up from your export. The installer is closed.</div>

    <p class="mt-4 text-sm">Sign in with the email and password you gave the installer.</p>

    <p class="mt-4 text-sm">On a server you set up yourself, keep the queue worker, the scheduler and Reverb running, as <a class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ \App\Support\HelpSite::url('self-hosting/bare-metal.html#keep-tekstacks-running') }}">the self-hosting guide</a> shows.</p>

    <a href="{{ $signIn }}" class="btn mt-6 w-full bg-gray-900 text-gray-100 hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-800 dark:hover:bg-white">Sign in</a>
</x-layouts::install>
