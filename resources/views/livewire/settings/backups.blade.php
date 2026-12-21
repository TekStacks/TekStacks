<div class="space-y-6">
    <x-heading title="Backups">
        <p>Every night TekStacks backs up its database, your files on this server and its keys into one archive, and keeps the newest {{ \App\Console\Commands\TekStacksBackup::KEEP }}. Turn it off here if you back up another way.</p>
        <p>Archives go in <code>{{ $folder }}</code> on the server. Each holds the keys that open every encrypted field and the Vault, so store copies like a password. If a backup fails, every Admin is told.</p>
    </x-heading>

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex justify-end gap-2">
            <x-filament::button type="submit" wire:loading.attr="disabled">Save</x-filament::button>
        </div>
    </form>

    <x-filament-actions::modals />
</div>
