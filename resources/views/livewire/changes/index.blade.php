<div>
    <x-heading title="Change management">
        <p>Changes to {{ app(\App\Tenancy\Tenancy::class)->tenant()->managesClients() ? 'this client\'s' : 'your' }} systems, planned and done, newest first: a firewall rule, a user added to a group, a share's permissions, a switch replaced. Each records why, who asked, who did it, what it touched, how to undo it and the ticket it came from. Changes can need approval before they are done (Settings).</p>
        <p>Edits inside TekStacks are in the activity log already. This is for changes made in the systems you document.</p>
    </x-heading>
    {{ $this->table }}
</div>
