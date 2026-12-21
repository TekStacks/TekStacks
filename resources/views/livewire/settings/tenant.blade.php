<div>
    <x-heading title="Settings">
        <p>How TekStacks works for your company: its name and time zone, which equipment fields are shown or required, and how long each type of equipment lasts before it reaches end of life.</p>
    </x-heading>
    <form wire:submit="save" class="space-y-6"
          x-data="{ dirty: false }"
          x-on:input="if (! $event.target.closest('[data-autosaves]')) dirty = true" x-on:change="if (! $event.target.closest('[data-autosaves]')) dirty = true"
          x-on:click="if ($event.target.closest('[role=switch]')) dirty = true"
          x-on:settings-saved.window="dirty = false"
          x-on:beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = '' }">
        {{ $this->form }}
        <div class="flex items-center justify-end gap-3">
            <span x-cloak x-show="dirty" class="text-sm font-medium text-amber-600 dark:text-amber-400">Unsaved changes</span>
            <x-filament::button type="submit">Save</x-filament::button>
        </div>
    </form>
    @if (app(\App\Branding\VersionNotice::class)->shown())
        <p class="mt-6 text-sm text-gray-500 dark:text-gray-400">TekStacks Version {{ app(\App\Modules\CoreVersion::class)->version }}</p>
    @endif
    <x-filament-actions::modals />
</div>
