<?php

namespace App\Install;

use App\Models\Tenant;

class FinishImport
{
    public function __construct(
        private readonly RecordInstallState $state,
        private readonly CloseInstaller $close,
        private readonly ReleaseCheck $releaseCheck,
    ) {}

    /** @throws InstallStepFailed When no company was imported, or its import is still running. Nothing is written. */
    public function __invoke(bool $releaseCheck): Tenant
    {
        $company = Tenant::query()->oldest('id')->first();
        if ($company === null) {
            throw new InstallStepFailed('No company was imported, so the install is not finished.');
        }
        if ($company->staged()) {
            throw new InstallStepFailed('The import is still running, so the install is not finished. Reload this page when it ends.');
        }

        $this->releaseCheck->choose($releaseCheck);
        $this->state->seal();
        ($this->close)();

        return $company;
    }
}
