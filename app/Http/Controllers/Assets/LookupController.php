<?php

namespace App\Http\Controllers\Assets;

use App\Assets\AssetLookup;
use App\Assets\MacAddress;
use App\Models\Asset;
use App\Search\GlobalSearch;
use App\Tenancy\WorkingClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LookupController
{
    /**
     * The search box: a scanned or typed tag or serial that matches one piece of equipment opens it;
     * anything else lists exact equipment matches, then everything else that matches, by kind.
     */
    public function __invoke(Request $request, AssetLookup $lookup, GlobalSearch $search, WorkingClient $client)
    {
        $code = trim((string) $request->query('code'));
        $matches = Gate::allows('viewAny', Asset::class) ? $lookup->find($code)->load(['type', 'manufacturer', 'organization']) : collect();

        if ($matches->count() === 1) {
            $asset = $matches->first();

            $client->follow($request, $asset);

            return redirect()->route('assets.show', $asset);
        }

        return view('assets.lookup', ['code' => $code, 'mac' => MacAddress::normalize($code), 'matches' => $matches, 'groups' => $search->for($request->user(), $code)]);
    }
}
