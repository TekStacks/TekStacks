<?php

namespace App\Tenancy;

final class NoBannedNames implements BannedNameCheck
{
    public function blocksSubdomain(string $slug): bool
    {
        return false;
    }

    public function blocksDomain(string $host): bool
    {
        return false;
    }
}
