<?php

namespace App\Imports;

/**
 * Where incoming updates come from: a key stored on each batch and update, the name the screens and the activity log
 * show, and its kind (`file` for an upload, `sync` for a connected service). A source that signs in somewhere names
 * the credentials each of its connections holds; one that names none needs no connection. Every credential is a secret,
 * typed into a masked field, unless the source lists it as plain.
 *
 * @api
 */
final readonly class Source
{
    /**
     * @param  array<string, string>  $credentials  each credential's key and the label its field shows
     * @param  list<string>  $plain  the credential keys that are not secrets, such as an address, typed in plain text
     */
    public function __construct(public string $key, public string $name, public string $kind, public array $credentials = [], public array $plain = []) {}

    /** Whether a company adds connections to use it, each with its own credentials. */
    public function needsConnection(): bool
    {
        return $this->credentials !== [];
    }

    /** Whether the credential is a secret, masked as it is typed. */
    public function isSecret(string $key): bool
    {
        return ! in_array($key, $this->plain, true);
    }
}
