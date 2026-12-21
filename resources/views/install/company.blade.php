<x-layouts::install title="Install TekStacks">
    <x-install.connected />

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Next: your company and first admin</h2>
    <p class="mt-1 text-sm">Name your company and the admin who signs in first. The admin adds everyone else in Settings. Finishing seals the install: the installer closes and you are signed in.</p>

    @isset($error)
        <div role="alert" class="mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $error }}</div>
    @endisset

    <form method="POST" action="/install/company" class="mt-4 space-y-4">
        @csrf
        <x-field label="Company name" name="company" :value="$values['company'] ?? ''" autocomplete="organization" required autofocus />
        <x-field label="Your name" name="name" :value="$values['name'] ?? ''" autocomplete="name" required />
        <x-field label="Email" name="email" type="email" :value="$values['email'] ?? ''" autocomplete="email" required />
        <x-field label="Password" name="password" type="password" autocomplete="new-password" required />
        <x-field label="Confirm password" name="password_confirmation" type="password" autocomplete="new-password" required />
        <div>
            <label for="timezone" class="block text-sm font-medium mb-1">Time zone</label>
            <select id="timezone" name="timezone" class="form-select w-full" data-chosen="{{ isset($values['timezone']) ? 'true' : 'false' }}">
                @foreach (timezone_identifiers_list() as $zone)
                    <option value="{{ $zone }}" @selected(($values['timezone'] ?? 'UTC') === $zone)>{{ $zone }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Times are shown in this zone. You can change it later in Settings.</p>
            @error('timezone')
                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="release_check" value="1" @checked(($values['release_check'] ?? '') === '1') class="form-checkbox">
                <span>Check for new releases</span>
            </label>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Once a day TekStacks sends its version number, and nothing else, to tekstacks.org to learn whether a newer release is out.</p>
            @error('release_check')
                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
            @enderror
        </div>
        <x-button>Finish installing</x-button>
    </form>

    <script>
        // Start on this browser's time zone, unless the form came back with one chosen.
        (() => {
            const select = document.getElementById('timezone');
            const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (select.dataset.chosen !== 'true' && [...select.options].some((option) => option.value === zone)) {
                select.value = zone;
            }
        })();
    </script>
</x-layouts::install>
