<x-layouts::tenant>
    <div class="space-y-6">
        <x-heading title="Tasks">
            <p>The team's to do list. Add a task for yourself, someone else or anyone, with a due date if it has one. Tasks about a piece of equipment are added from its page. Home shows the same list.</p>
        </x-heading>

        <livewire:dashboard.tasks :on-page="true" />
    </div>
</x-layouts::tenant>
