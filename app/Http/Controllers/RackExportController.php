<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\Models\Rack;
use App\Network\RackExport;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Downloads a rack as a PDF drawing or a spreadsheet (CSV) of everything in it. */
class RackExportController
{
    public function __invoke(Rack $rack, string $format, RackExport $export): Response
    {
        $name = Str::slug($rack->name) ?: 'rack';
        Audit::record('network', 'rack_exported', $rack, ['format' => $format]);

        return $format === 'pdf'
            ? response($export->pdf($rack), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$name}.pdf\""])
            : response($export->csv($rack), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$name}.csv\""]);
    }
}
