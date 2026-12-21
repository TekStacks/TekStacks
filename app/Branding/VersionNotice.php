<?php

namespace App\Branding;

use Illuminate\Container\Attributes\Bind;

/**
 * Whether the install shows which TekStacks it runs: the footer on every signed in page (TekStacks, the version linked
 * to its release, and the project site) and the version in Settings. The core shows it; Cloud's tenancy package hides
 * it.
 *
 * @api
 */
#[Bind(ShowVersionNotice::class)]
interface VersionNotice
{
    public function shown(): bool;
}
