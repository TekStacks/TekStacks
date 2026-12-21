<?php

namespace App\Branding;

/** The core's default: the footer and the version in Settings are shown. */
final class ShowVersionNotice implements VersionNotice
{
    public function shown(): bool
    {
        return true;
    }
}
