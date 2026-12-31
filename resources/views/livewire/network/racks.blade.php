<div>
    <x-heading title="Racks">
        <p>Racks at {{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? 'this client\'s' : 'your' }} locations, each drawn as a front view from the equipment placed in it. Place equipment from its Network section: the rack, the lowest U it fills and its height.</p>
    </x-heading>
    {{ $this->table }}
</div>
