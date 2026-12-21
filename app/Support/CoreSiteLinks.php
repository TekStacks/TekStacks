<?php

namespace App\Support;

final class CoreSiteLinks implements SiteLinks
{
    public function terms(): ?string
    {
        return null;
    }

    public function privacy(): ?string
    {
        return null;
    }

    public function help(?string $page = null): string
    {
        return HelpSite::url($page);
    }
}
