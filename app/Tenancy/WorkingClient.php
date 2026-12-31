<?php

namespace App\Tenancy;

use App\Http\Middleware\ResolveTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Moves a signed in person to the client of a record they are about to open, whose page is out of reach otherwise. */
final class WorkingClient
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * From the next request on, the person works in $record's client. Nothing changes when they already do, or in a
     * company that does not manage clients.
     *
     * @param  Model  $record  a record the person may see, of the current company
     */
    public function follow(Request $request, Model $record): void
    {
        $client = (int) $record->getAttribute('organization_id');

        if ($client !== (int) $this->tenancy->organization()->getKey() && $this->tenancy->tenant()->managesClients()) {
            $request->session()->put(ResolveTenant::SESSION_KEY, $client);
        }
    }
}
