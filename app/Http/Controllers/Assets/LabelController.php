<?php

namespace App\Http\Controllers\Assets;

use App\Labels\PrintLabels;
use App\Models\Asset;
use App\Models\LabelTemplate;
use Illuminate\Http\Request;

/**
 * A label by link: the company's default template as a PDF, or ZPL with ?format=zpl. Fetching it counts
 * as printing it.
 */
class LabelController
{
    public function __invoke(Asset $asset, Request $request, PrintLabels $print)
    {
        abort_if(blank($asset->asset_tag), 404, 'This equipment has no tag to print.');
        abort_unless(PrintLabels::allowed(), 403);

        return $print->download($request->user(), collect([$asset]), LabelTemplate::default(), $request->query('format') === 'zpl' ? 'zpl' : 'pdf');
    }
}
