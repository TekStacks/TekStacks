<?php

namespace App\Support;

use Illuminate\Container\Attributes\Bind;

#[Bind(CoreSiteLinks::class)]
interface SiteLinks
{
    /** The terms of service, or null when the installation has none. */
    public function terms(): ?string;

    /** The privacy policy, or null when the installation has none. */
    public function privacy(): ?string;

    public function help(?string $page = null): string;
}
