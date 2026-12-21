<?php

namespace App\Mail;

use Illuminate\Container\Attributes\Bind;

/**
 * Whether the install's Mail settings are offered in Settings. The core's default shows them, to the Settings
 * permission; a package that makes the install serve many companies binds its own answer, since one company's Admin
 * must never set mail for every company.
 *
 * @api
 */
#[Bind(ShowMailSettings::class)]
interface MailSettingsVisibility
{
    public function shown(): bool;
}
