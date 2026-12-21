<x-auth-card :title="'Join '.$user->tenant->name" :subtitle="'Choose a password for '.$user->email.'.'">
    <form wire:submit="accept" class="space-y-4">
        <x-field label="Your name" name="name" wire:model="name" autocomplete="name" required />
        <x-field label="Password" name="password" type="password" wire:model="password" autocomplete="new-password" required />
        <x-field label="Confirm password" name="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" required />
        <x-button wire:loading.attr="disabled">Join</x-button>
    </form>
</x-auth-card>
