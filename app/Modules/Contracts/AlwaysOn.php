<?php

namespace App\Modules\Contracts;

/**
 * Declared by a package that is always on, alongside Module: it is listed with the installed packages but never enabled
 * or disabled, and ModuleRegistry::enabled() is true for it with no database row. A package without it is turned on
 * and off by whoever manages packages.
 *
 * @api
 */
interface AlwaysOn {}
