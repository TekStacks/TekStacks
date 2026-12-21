<?php

namespace App\Http\Resources;

use App\Auth\Actor;
use Illuminate\Http\Request;

/**
 * The reader a request carries: an actor the API pipeline put on the request under ATTRIBUTE (a company token, or the
 * person behind an assistant), otherwise the signed in user. Nobody means nothing hidden is shown.
 */
class RequestActor implements ActorResolver
{
    public const ATTRIBUTE = 'resources.actor';

    public function actor(Request $request): ?Actor
    {
        $actor = $request->attributes->get(self::ATTRIBUTE) ?? $request->user();

        return $actor instanceof Actor ? $actor : null;
    }
}
