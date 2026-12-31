<?php

namespace App\Http\Controllers;

use App\Support\RecordLink;
use App\Tenancy\WorkingClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Opens a record of any client from an emailed or calendar link, moving the person to its client first. */
class OpenRecordController
{
    public function __invoke(Request $request, string $record, WorkingClient $client): RedirectResponse
    {
        // The same 404 for a record that does not exist and one the person may not see, and neither moves them.
        $found = RecordLink::find($request->user(), $record) ?? abort(404);
        $client->follow($request, $found);

        return redirect()->to(RecordLink::page($found));
    }
}
