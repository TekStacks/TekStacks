<div>
    <x-heading title="Circuits">
        <p>{{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? 'This client\'s' : 'Your' }} internet lines, MPLS links, point to point circuits and dark fiber runs: the provider and circuit ID, both ends and the equipment each lands on, who to call, and what it costs. Providers come from Vendors.</p>
    </x-heading>
    {{ $this->table }}
</div>
