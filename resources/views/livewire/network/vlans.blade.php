<div>
    <x-heading title="VLANs">
        <p>The VLANs on {{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? 'this client\'s' : 'your' }} network: the number, what each is for, and the locations it reaches, such as every site on a fiber ring. Leave the locations empty for a VLAN at every location. A number can be used once per location, and a VLAN at every location keeps its number to itself. Subnets on a VLAN are at its locations.</p>
    </x-heading>
    {{ $this->table }}
</div>
