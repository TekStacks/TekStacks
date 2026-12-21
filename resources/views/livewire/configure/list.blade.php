<div>
    <x-heading :title="$title">
        @switch($title)
            @case('Locations')
                <p>Where equipment lives and where people work: offices, closets, a warehouse, Remote. Equipment and employees each pick one, and check in asks where equipment is going back to.</p>
                @break
            @case('Departments')
                <p>Departments employees belong to. Equipment someone holds counts toward their department; shared equipment nobody holds, like a copier, can be given a department of its own.</p>
                @break
            @default
                <p>Things that go out with equipment, such as a charger, dock or mouse. They are suggested when you assign equipment and checked off when it comes back, so missing items are recorded.</p>
        @endswitch
    </x-heading>
    {{ $this->table }}
</div>
