<div>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <x-heading title="Roles" class="mb-0">
            <p>Every company starts with Admin, Manager, Technician and Viewer. Change what Manager, Technician and Viewer can do, or add your own roles, then give people a role on the Users page.</p>
            <p>Admin always has every permission, and running the company (users, roles, settings, billing, the activity log) stays with Admins.</p>
        </x-heading>
        {{ $this->createAction }}
    </div>

    <div class="grid gap-6 lg:grid-cols-4">
        <nav class="space-y-1 lg:col-span-1">
            @foreach ($roles as $item)
                <button type="button" wire:click="select('{{ $item->public_id }}')" @class([
                    'flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-sm',
                    'bg-white font-semibold text-gray-800 shadow-xs dark:bg-gray-800 dark:text-gray-100' => $item->is($current),
                    'hover:bg-white/60 dark:hover:bg-gray-800/60' => ! $item->is($current),
                ])>
                    <span>{{ $item->name }}</span>
                    <span class="text-xs font-normal text-gray-500">{{ trans_choice(':count person|:count people', $item->users_count) }}</span>
                </button>
            @endforeach
        </nav>

        <div class="space-y-4 lg:col-span-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">{{ $current->name }}</h2>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        @if ($current->isAdmin()) Every permission, always.
                        @elseif ($current->isBuiltIn()) A built in role. Change it here, or reset it to the default.
                        @else A role this company made.
                        @endif
                    </p>
                </div>
                <div class="flex gap-2">
                    {{ $this->renameAction }}
                    {{ $this->resetAction }}
                    {{ $this->deleteAction }}
                </div>
            </div>

            <form wire:submit="save" class="space-y-4">
                {{ $this->form }}
                @unless ($current->isAdmin())
                    <div class="flex justify-end">
                        <x-filament::button type="submit">Save</x-filament::button>
                    </div>
                @endunless
            </form>
        </div>
    </div>

    <x-filament-actions::modals />
</div>
