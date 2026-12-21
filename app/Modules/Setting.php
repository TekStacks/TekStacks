<?php

namespace App\Modules;

/**
 * One entry in a package's settings manifest (Module::settings()).
 *
 * @api
 */
final readonly class Setting
{
    /**
     * @param  string  $key  Unique within the package, such as `api_key`.
     * @param  string  $label  What a person sees beside the field.
     * @param  bool  $sensitive  Stored encrypted and never shown back once saved, for keys, tokens and passwords.
     */
    public function __construct(
        public string $key,
        public string $label,
        public bool $sensitive = false,
    ) {}
}
