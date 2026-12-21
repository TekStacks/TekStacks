<?php

namespace App\Http\Resources;

use App\Auth\Actor;
use Illuminate\Http\Request;

/**
 * Who a resource is being read for, so it can leave out what that reader may not see.
 */
interface ActorResolver
{
    public function actor(Request $request): ?Actor;
}
