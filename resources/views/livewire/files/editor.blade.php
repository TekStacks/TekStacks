<div>
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $file ? 'Edit '.$file->name : 'New snippet' }}</h1>
        <a href="{{ $file ? route('files.show', $file) : route('files.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Cancel</a>
    </div>

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex justify-end">
            <x-filament::button wire:loading.attr="disabled" type="submit">Save</x-filament::button>
        </div>
    </form>
</div>
