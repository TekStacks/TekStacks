<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\MeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /v1/me: the token itself, its company, permissions, client, expiry and the plan features that decide its reach.
 *
 * @group Your token
 * What the token in the request is: its company, permissions, client and expiry, and the plan features that decide what it reaches.
 */
class MeController extends ApiController
{
    /**
     * The token itself
     *
     * Its name, company, permissions, client and expiry, and the plan features its reach depends on. A good first
     * request. Any token.
     *
     * @response {"data":{"id":"tok_Xk3Tq9WvLm","object":"token","name":"RMM sync","company":{"id":"ten_Hq2Lp8RtZx","name":"Summit IT"},"permissions":["assets.view","assets.update","employees.view"],"client":null,"expires_at":"2027-10-16T00:00:00Z","features":["documentation","files","network","services","checklists","licenses","change_log"]}}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $token = $this->token($request)->loadMissing('organization');

        return (new MeResource($token))->response();
    }
}
