<?php

namespace App\Accounts;

/** Where a company stands, as the bound AccountStatus says. Core decides what each state may reach; never why. */
enum AccountState: string
{
    /** Usable, with nothing to say. */
    case Active = 'active';

    /** Usable, on a trial. */
    case Trial = 'trial';

    /** Held by sign up review: it reaches only the page saying so. */
    case Held = 'held';

    /** Waiting for whoever signed up to verify their email. */
    case Pending = 'pending';

    /** Paused or ended: locked until someone allowed to pay unlocks it. */
    case Paused = 'paused';

    /** Locked: pending or paused. The API and assistants refuse it. */
    public function locked(): bool
    {
        return $this === self::Pending || $this === self::Paused;
    }

    /** Neither locked nor on a trial: its say counts in the shared device library. */
    public function established(): bool
    {
        return ! $this->locked() && $this !== self::Trial;
    }
}
