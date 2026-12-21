<div>
    <x-heading title="Employees">
        <p>The people equipment is assigned to. They do not sign in to TekStacks; users do.</p>
        <p>Add them by hand or import a CSV. Someone who leaves is marked as left: their history stays, and equipment can no longer be assigned to them.</p>
    </x-heading>
    @foreach ($sections as $section)
        @livewire($section->component, key('section-'.$section->component))
    @endforeach
    {{ $this->table }}
    <x-filament-actions::modals />
</div>
