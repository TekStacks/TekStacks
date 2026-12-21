<div class="space-y-6">
    <x-heading title="Mail">
        <p>Whether TekStacks sends mail, and the SMTP server it sends through. With mail off nothing is mailed: invites give you a join link to pass on, and reminders and notices land in the Inbox.</p>
        <p>Saving writes the server's .env file, the same settings <code>php artisan mail:setup</code> writes. The password is never shown again; leave it blank to keep it. Send test mails you with the settings as saved.</p>
    </x-heading>

    @if ($onServer)
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
            <p class="font-semibold text-gray-800 dark:text-gray-100">Set on the server</p>
            <p>The server's environment sets mail, or TekStacks cannot write its .env file, so mail is shown here read-only. Change it on the server.</p>
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex justify-end gap-2">
            <x-filament::button type="button" color="gray" wire:click="sendTest" wire:loading.attr="disabled">Send test</x-filament::button>
            @unless ($onServer)
                <x-filament::button type="submit" wire:loading.attr="disabled">Save</x-filament::button>
            @endunless
        </div>
    </form>

    <x-filament-actions::modals />
</div>
