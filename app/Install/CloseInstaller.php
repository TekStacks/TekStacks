<?php

namespace App\Install;

use Illuminate\Support\Facades\Artisan;

/**
 * Deletes the install token and clears the caches once an install is sealed, so a cached route or configuration cannot
 * keep the installer open, and deletes any backup or export upload a browser left behind.
 */
class CloseInstaller
{
    public function __construct(private readonly InstallToken $token, private readonly RestoreUpload $uploads, private readonly ExportUpload $exports) {}

    public function __invoke(): void
    {
        $this->token->delete();
        $this->uploads->discardAll();
        $this->exports->discardAll();
        foreach (['cache:clear', 'config:clear', 'route:clear', 'event:clear', 'view:clear'] as $command) {
            Artisan::call($command);
        }
    }
}
