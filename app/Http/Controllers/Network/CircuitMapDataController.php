<?php

namespace App\Http\Controllers\Network;

use App\Network\CircuitMaps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the circuit map draws, for the current client (App\Network\CircuitMaps::data). */
class CircuitMapDataController
{
    public function __invoke(Request $request, CircuitMaps $maps): JsonResponse
    {
        return response()->json($maps->data($request->user()))->header('Cache-Control', 'no-store, private');
    }
}
