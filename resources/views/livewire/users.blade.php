<div>
    <x-heading title="Users">
        <p>The people who sign in to TekStacks, and what each may do: <strong>Admin</strong> (everything, including users, settings and billing), <strong>Manager</strong> (all the day to day work, approvals and clients), <strong>Technician</strong> (add and assign equipment, and keep documentation, network, software and checklists up to date) and <strong>Viewer</strong> (read only). See Roles for exactly what each may do.</p>
        <p>{{ \App\Mail\MailSwitch::on() ? 'Invite someone by email.' : 'Invite someone and you get a one-time join link to send them yourself.' }} Deactivating a user signs them out everywhere and keeps their history.</p>
        @foreach ($explanations as $explanation)
            <p>{{ $explanation }}</p>
        @endforeach
    </x-heading>
    @if ($seats !== null)
        <div class="mb-4 flex flex-wrap items-center gap-3 text-sm text-gray-600 dark:text-gray-400">
            <span><span class="font-semibold text-gray-800 dark:text-gray-100">{{ $teamMembers }} of {{ $seats }} team {{ str('member')->plural($seats) }} used</span>@if ($decreaseFrom), {{ $paidSeats }} until {{ $decreaseFrom->local()->toFormattedDateString() }}@endif. Each person you invite or turn back on counts as a team member.</span>
            @if ($addSeatsUrl)
                <x-filament::button tag="a" :href="$addSeatsUrl" color="gray" size="sm">Add team members</x-filament::button>
            @endif
        </div>
    @endif
    {{ $this->table }}
    @foreach ($sections as $section)
        <div class="mt-6">@livewire($section->component, key('section-'.$section->component))</div>
    @endforeach
</div>
