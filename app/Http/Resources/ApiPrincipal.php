<?php

namespace App\Http\Resources;

use App\Models\Organization;
use DateTimeInterface;

/**
 * What /v1/me describes: a company token.
 */
interface ApiPrincipal
{
    /** Its public id, `tok_...`. */
    public function publicId(): string;

    public function name(): string;

    /** @return list<string> */
    public function permissions(): array;

    /** The one client it is limited to, or null for all clients. */
    public function client(): ?Organization;

    public function expiresAt(): ?DateTimeInterface;
}
