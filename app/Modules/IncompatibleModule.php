<?php

namespace App\Modules;

use App\Modules\Contracts\Module;
use RuntimeException;

/**
 * Thrown when a package declares a core range the running core is outside. Thrown from the package's provider, it
 * stops boot, so a mismatched package fails loudly instead of misbehaving.
 *
 * @api
 */
final class IncompatibleModule extends RuntimeException
{
    public static function for(Module $module, CoreVersion $core): self
    {
        return new self(sprintf(
            'Package %s (%s) supports TekStacks core %s, but this core is %s. Update the package or the core.',
            $module->label(),
            $module->key(),
            $module->coreVersion(),
            $core->version,
        ));
    }
}
