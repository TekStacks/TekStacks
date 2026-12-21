<x-layouts::install title="Install TekStacks">
    <x-install.connected :redis="false" />

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Connect Redis, or skip it</h2>
    <p class="mt-1 text-sm">Redis makes the cache and background work faster on a busy install. Enter your Redis server and TekStacks tests it, then keeps its cache and queue there. Without Redis, both stay in the database, which is fine for a small install.</p>

    @isset($error)
        <div role="alert" class="mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $error }}</div>
    @endisset

    <form method="POST" action="/install/redis" class="mt-4 space-y-4">
        @csrf
        <x-field label="Host" name="host" :value="$values['host'] ?? '127.0.0.1'" autocomplete="off" required autofocus hint="The server's name or IP address, as this server reaches it." />
        <x-field label="Port" name="port" type="number" :value="$values['port'] ?? '6379'" min="1" max="65535" required />
        <x-field label="Password" name="password" type="password" autocomplete="new-password" hint="Leave it empty when your Redis has none." />
        <x-button>Connect Redis</x-button>
    </form>

    <form method="POST" action="/install/redis/skip" class="mt-3">
        @csrf
        <button type="submit" class="btn w-full border-gray-200 bg-white text-gray-800 hover:border-gray-300 dark:border-gray-700/60 dark:bg-gray-800 dark:text-gray-300 dark:hover:border-gray-600">Skip, keep everything in the database</button>
    </form>

    @if (! empty($current))
        <a href="/install" class="btn mt-3 w-full border-gray-200 bg-white text-gray-800 hover:border-gray-300 dark:border-gray-700/60 dark:bg-gray-800 dark:text-gray-300 dark:hover:border-gray-600">Keep the current Redis</a>
    @endif
</x-layouts::install>
