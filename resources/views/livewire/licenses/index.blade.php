<div>
    <x-heading title="Software">
        <p>The software {{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? 'this client uses' : 'your company uses' }}, the licenses bought for each, and who or what has a seat. Keys are stored encrypted and shown only when revealed.</p>
    </x-heading>
    {{ $this->table }}
</div>
