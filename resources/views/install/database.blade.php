<x-layouts::install title="Install TekStacks">
    @if (! empty($current))
        <x-install.connected :redis="app(App\Install\InstallSteps::class)->redisDone()" />
    @else
        <div class="rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">The installer is unlocked in this browser.</div>
    @endif

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Connect your database</h2>
    <p class="mt-1 text-sm">TekStacks keeps everything in MariaDB. Create an empty database and a user that may use it, then enter them here. TekStacks tests the connection, sets up its tables and saves the settings.</p>

    @isset($error)
        <div role="alert" class="mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $error }}</div>
    @endisset

    <form method="POST" action="/install/database" class="mt-4 space-y-4">
        @csrf
        <x-field label="Host" name="host" :value="old('host', $values['host'] ?? '127.0.0.1')" autocomplete="off" required autofocus hint="The server's name or IP address, as this server reaches it." />
        <x-field label="Port" name="port" type="number" :value="old('port', $values['port'] ?? '3306')" min="1" max="65535" required />
        <x-field label="Database" name="database" :value="old('database', $values['database'] ?? 'tekstacks')" autocomplete="off" required />
        <x-field label="User" name="username" :value="old('username', $values['username'] ?? 'tekstacks')" autocomplete="off" required />
        <x-field label="Password" name="password" type="password" autocomplete="new-password" />
        <x-button>Connect</x-button>
    </form>

    @if (! empty($current))
        <a href="/install" class="btn mt-3 w-full border-gray-200 bg-white text-gray-800 hover:border-gray-300 dark:border-gray-700/60 dark:bg-gray-800 dark:text-gray-300 dark:hover:border-gray-600">Keep the current database</a>
    @endif
</x-layouts::install>
