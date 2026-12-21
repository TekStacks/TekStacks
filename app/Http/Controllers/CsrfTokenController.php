<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A fresh CSRF token for a page left open, so its form still posts. */
class CsrfTokenController
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(['token' => $request->session()->token()])->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }
}
