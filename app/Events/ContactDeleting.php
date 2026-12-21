<?php

namespace App\Events;

use App\Models\Contact;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A contact is about to be deleted, inside the delete's transaction, so a module clears what points at it and a
 * failed delete undoes that too.
 */
class ContactDeleting
{
    use Dispatchable;

    public function __construct(public readonly Contact $contact) {}
}
