<?php

namespace App\Exports;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Jobs\BuildDataExport;
use App\Models\DataExport;
use App\Models\User;
use App\Writes\Authorize;
use App\Writes\Conflict;

/**
 * Asks for the company's records as spreadsheet files, built in the background and emailed as a link to whoever asked.
 * Former records (people who left, disposed equipment, archived lists) can be left out.
 * Needs settings.manage, and one export at a time, once a week (DataExport::refusal).
 */
final class RequestDataExport
{
    public function __invoke(?Actor $actor, bool $includeFiles = false, bool $leaveOutFormer = false): DataExport
    {
        Authorize::to($actor, 'settings.manage');
        if ($refusal = DataExport::refusal()) {
            throw new Conflict($refusal);
        }

        $export = new DataExport;
        $export->forceFill(['requested_by_user_id' => $actor instanceof User ? $actor->getKey() : null, 'include_files' => $includeFiles,
            'leave_out_former' => $leaveOutFormer])->save();
        Audit::record('settings', 'data_export_requested', $export, ['include_files' => $includeFiles, 'leave_out_former' => $leaveOutFormer]);
        BuildDataExport::dispatch($export->getKey());

        return $export;
    }
}
