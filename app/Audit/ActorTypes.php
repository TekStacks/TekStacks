<?php

namespace App\Audit;

/**
 * Who can be recorded as acting in the activity log, by the actor_type each entry stores (Audit::as()), labeled as the
 * Actor filter shows them: the core's, then those packages add from their service provider's boot():
 *
 *     $this->app->make(ActorTypes::class)->add('robot', 'Robot');
 *
 * @api
 */
final class ActorTypes
{
    /** @var array<string, string> */
    private array $types = [
        'user' => 'User',
        'guest' => 'Guest',
        'system' => 'System',
        'sync' => 'Sync',
        'api' => 'API',
        'admin' => 'Platform admin',
        'employee' => 'Employee',
        'console' => 'Console',
        'source' => 'Source',
    ];

    public function add(string $type, string $label): static
    {
        $this->types[$type] = $label;

        return $this;
    }

    /** @return array<string, string> actor_type => label, the core's first */
    public function options(): array
    {
        return $this->types;
    }
}
