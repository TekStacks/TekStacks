<div>
    <x-heading title="Vendors">
        <p>Who you buy equipment and warranties from, with their support contacts, so the right phone number or portal is one click away from a broken laptop.</p>
        @if (app(\App\Tenancy\Tenancy::class)->tenant()->managesClients())
            <p>Vendors are shared by every client in your company.</p>
        @endif
    </x-heading>
    {{ $this->table }}
</div>
