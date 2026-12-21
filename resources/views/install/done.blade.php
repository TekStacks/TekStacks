<x-layouts::install title="TekStacks is installed">
    <div class="rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">{{ $company }} is set up and you are signed in as {{ $email }}. The installer is closed.</div>

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Keep TekStacks running</h2>
    @if (\App\Install\DockerStack::running())
        <p class="mt-1 text-sm">The queue worker, the scheduler and the websocket server are already running in the Docker stack, and start by themselves with it. Nothing else to set up.</p>
        <p class="mt-3 text-sm"><a class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ \App\Support\HelpSite::url('self-hosting/docker-compose.html#run-a-command') }}">The Docker compose guide</a> shows how to run a command, make a backup or read the logs.</p>
    @else
        <p class="mt-1 text-sm">A self-hosted install without Docker keeps each of these running, for example as a systemd service:</p>
        <ul class="mt-3 space-y-3 text-sm">
            <li>
                The queue worker, which sends mail and runs background work:
                <pre class="mt-1 whitespace-pre-wrap break-all rounded-lg bg-gray-100 px-3 py-2 text-gray-800 dark:bg-gray-900 dark:text-gray-100"><code>php artisan queue:work</code></pre>
            </li>
            <li>
                The scheduler, from cron every minute, for reminders and backups:
                <pre class="mt-1 whitespace-pre-wrap break-all rounded-lg bg-gray-100 px-3 py-2 text-gray-800 dark:bg-gray-900 dark:text-gray-100"><code>* * * * * cd {{ base_path() }} &amp;&amp; php artisan schedule:run</code></pre>
            </li>
            <li>
                Reverb, which updates pages live:
                <pre class="mt-1 whitespace-pre-wrap break-all rounded-lg bg-gray-100 px-3 py-2 text-gray-800 dark:bg-gray-900 dark:text-gray-100"><code>php artisan reverb:start</code></pre>
            </li>
        </ul>
        <p class="mt-3 text-sm"><a class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ \App\Support\HelpSite::url('self-hosting/bare-metal.html#keep-tekstacks-running') }}">The self-hosting guide</a> shows how.</p>
    @endif

    <a href="{{ $home }}" class="btn mt-6 w-full bg-gray-900 text-gray-100 hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-800 dark:hover:bg-white">Go to your dashboard</a>
</x-layouts::install>
