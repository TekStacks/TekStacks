<div>
    <x-heading title="Services">
        <p>{{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? 'This client\'s' : 'Your' }} domains, SSL certificates, hosting and subscriptions: where each was bought, the account there, what it costs and when it expires. Soonest expiry first. Keep logins in your password manager; the notes can say which entry.</p>
    </x-heading>
    {{ $this->table }}
</div>
