<div>
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $change ? 'Edit change' : 'Record a change' }}</h1>
        <a href="{{ $change ? route('changes.show', $change) : route('changes.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Cancel</a>
    </div>

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex justify-end">
            <x-filament::button type="submit" wire:loading.attr="disabled">Save</x-filament::button>
        </div>
    </form>
</div>
