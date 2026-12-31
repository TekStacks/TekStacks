<div>
    <x-heading title="Virtual machines">
        <p>{{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? 'This client\'s' : 'Your' }} virtual machines and virtual appliances (a firewall, load balancer or controller delivered as a VM). Each belongs to a cluster, or to a standalone host, and names the host it runs on now. They are not equipment: they have no tag or label, are never assigned or racked, and do not count toward your plan's equipment.</p>
    </x-heading>
    {{ $this->table }}
</div>
