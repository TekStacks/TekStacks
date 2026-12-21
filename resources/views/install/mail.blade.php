<x-layouts::install title="Install TekStacks">
    <x-install.connected />

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Set up mail, or skip it</h2>
    <p class="mt-1 text-sm">TekStacks mails invites, reminders and notices through an SMTP server, from your mail provider or your own. Without mail, invites give you a join link to pass on and notices land in each person's Inbox. You can change this later in Settings.</p>

    @isset($error)
        <div role="alert" class="mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $error }}</div>
    @endisset

    <form method="POST" action="/install/mail" class="mt-4 space-y-4">
        @csrf
        <x-field label="Host" name="host" :value="$values['host'] ?? ''" placeholder="smtp.example.com" autocomplete="off" required autofocus />
        <x-field label="Port" name="port" type="number" :value="$values['port'] ?? '587'" min="1" max="65535" required />
        <div>
            <label for="encryption" class="block text-sm font-medium mb-1">Encryption</label>
            <select id="encryption" name="encryption" class="form-select w-full">
                @foreach (\App\Mail\MailSettings::ENCRYPTIONS as $value => $label)
                    <option value="{{ $value }}" @selected(($values['encryption'] ?? 'tls') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">STARTTLS on port 587, SSL/TLS on port 465. None sends in the clear, for a relay on a trusted internal network only.</p>
            @error('encryption')
                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
            @enderror
        </div>
        <x-field label="Username" name="username" :value="$values['username'] ?? ''" autocomplete="off" hint="Leave it empty when your server needs no sign in." />
        <x-field label="Password" name="password" type="password" autocomplete="new-password" />
        <x-field label="From address" name="from_address" type="email" :value="$values['from_address'] ?? ''" autocomplete="off" required hint="The address TekStacks' mail comes from." />
        <x-field label="From name" name="from_name" :value="$values['from_name'] ?? config('mail.from.name')" autocomplete="off" maxlength="255" hint="The name people see that mail come from." />
        <x-field label="Send a test message to" name="test_to" type="email" :value="$values['test_to'] ?? ''" autocomplete="email" hint="Optional. TekStacks saves the settings, then mails this address to show they work." />
        <x-button>Save mail settings</x-button>
    </form>

    <form method="POST" action="/install/mail/skip" class="mt-3">
        @csrf
        <button type="submit" class="btn w-full border-gray-200 bg-white text-gray-800 hover:border-gray-300 dark:border-gray-700/60 dark:bg-gray-800 dark:text-gray-300 dark:hover:border-gray-600">Skip, leave mail off</button>
    </form>
</x-layouts::install>
