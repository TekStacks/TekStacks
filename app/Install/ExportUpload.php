<?php

namespace App\Install;

use Illuminate\Support\Number;

/** The archive is untrusted, so it stays in this private folder from the upload through the import's read. */
class ExportUpload extends RestoreUpload
{
    protected const SESSION_KEY = 'install.import_upload';

    protected const EXTENSION = '.zip';

    public function maxBytes(): int
    {
        return (int) config('import.archive_bytes');
    }

    protected function tooLarge(): string
    {
        return 'The export is larger than the '.Number::fileSize($this->maxBytes(), maxPrecision: 1).' an import accepts.';
    }

    protected function folder(): string
    {
        return storage_path('framework/install-import');
    }
}
