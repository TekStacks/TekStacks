<?php

namespace App\Http\Controllers;

use App\Renewals\CalendarFeed;
use App\Renewals\Renewals;
use App\Tenancy\Tenancy;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/** A user's renewals as an iCalendar feed, for calendar apps that cannot sign in. */
class CalendarFeedController
{
    public function __invoke(string $token, CalendarFeed $feed, Renewals $renewals, Tenancy $tenancy): Response
    {
        $user = $feed->userFor($token);
        abort_unless($user && (int) $user->tenant_id === (int) $tenancy->tenant()->getKey(), 404);

        // The feed covers every client the user can work in.
        if ($tenancy->tenant()->managesClients()) {
            $tenancy->useAllOrganizations();
        }
        Auth::setUser($user);

        return response($feed->render($user, $renewals), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="renewals.ics"',
            'Cache-Control' => 'private, max-age=900',
        ]);
    }
}
