<x-layouts::install title="Install TekStacks">
    <p class="text-sm">Paste the install token that <code>php artisan tekstacks:install</code> printed on the server.</p>

    @isset($error)
        <div role="alert" class="mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $error }}</div>
    @endisset

    <form method="POST" action="/install" class="mt-4 space-y-4">
        @csrf
        <x-field label="Install token" name="token" type="password" autocomplete="off" required autofocus />
        <x-button>Continue</x-button>
    </form>
</x-layouts::install>
