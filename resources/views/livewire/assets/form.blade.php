<div>
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $asset ? 'Edit equipment' : 'Add equipment' }}</h1>
        <a href="{{ route('assets.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Back to equipment</a>
    </div>

    @if ($forEmployee && ($for = \App\Models\Employee::where('public_id', $forEmployee)->first()))
        <p class="mb-4 rounded-lg bg-blue-50 px-4 py-2 text-sm text-blue-800 dark:bg-blue-900/30 dark:text-blue-300">Assigned to {{ $for->name }} when saved.</p>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center justify-end gap-3">
            @if ($asset === null)
                @if ($addedInARow > 0)
                    <span class="mr-auto text-sm text-gray-600 dark:text-gray-400">{{ $addedInARow }} added so far</span>
                @endif
                <x-filament::button type="button" wire:click="saveAndAddAnother" wire:loading.attr="disabled" color="gray">Save and add another</x-filament::button>
            @endif
            <x-filament::button wire:loading.attr="disabled" type="submit">Save</x-filament::button>
        </div>
    </form>

    <x-filament-actions::modals />
</div>
