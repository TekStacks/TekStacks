<div class="space-y-6">
    <x-heading title="Updates">
        <p>Whether TekStacks checks once a day for a newer release. It sends only the version number it runs. When a newer release is out, Admins see a notice with its release notes and how to update, until one of them dismisses it.</p>
    </x-heading>

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex justify-end gap-2">
            <x-filament::button type="submit" wire:loading.attr="disabled">Save</x-filament::button>
        </div>
    </form>

    <x-filament-actions::modals />
</div>
