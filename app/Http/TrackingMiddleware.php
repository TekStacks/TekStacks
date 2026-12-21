<?php

namespace App\Http;

/**
 * The middleware group a package that records visits puts its middleware in, beside adding it to the web group. The
 * core has none of its own. A route that must set no cookie or record nothing (map tiles, a phone hand off) leaves the
 * group out with `withoutMiddleware(TrackingMiddleware::GROUP)`, which does nothing while no package defines it.
 *
 * @api
 */
final class TrackingMiddleware
{
    public const GROUP = 'tracking';
}
