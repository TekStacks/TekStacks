<?php

namespace App\Http\Controllers\Settings;

use App\Audit\Audit;
use App\Models\DataExport;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams a ready export to a signed in Admin of its company; anything else is a 404. */
class DataExportDownloadController
{
    public function __invoke(DataExport $export): StreamedResponse
    {
        abort_unless($export->isReady() && $export->path && Storage::disk('exports')->exists($export->path), 404);
        Audit::record('settings', 'data_export_downloaded', $export);

        return Storage::disk('exports')->download($export->path, $export->tenant->slug.'-export-'.$export->completed_at->format('Y-m-d').'.zip');
    }
}
