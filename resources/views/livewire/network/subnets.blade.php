<div>
    <x-heading title="Subnets">
        <p>{{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? 'This client\'s' : 'Your' }} networks, IPv4 and IPv6, with their gateway, DNS servers and DHCP pool. Open one to record the addresses in use and see the next free ones. A subnet on a VLAN is at the VLAN's locations; one without picks its own. The same network is never recorded twice at one location.</p>
    </x-heading>
    {{ $this->table }}
</div>
