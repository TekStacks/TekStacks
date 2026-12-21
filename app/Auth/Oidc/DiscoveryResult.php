<?php

namespace App\Auth\Oidc;

final class DiscoveryResult
{
    public function __construct(public readonly bool $found, public readonly string $message) {}
}
