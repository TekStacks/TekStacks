<?php

namespace App\Imports;

use App\Features\FeatureKey;
use App\Models\Tenant;

/**
 * Where incoming updates come from: a key stored on each batch and update, the name the screens and the activity log
 * show, and its kind (`file` for an upload, `sync` for a connected service). A source that signs in somewhere names
 * the credentials each of its connections holds; one that names none needs no connection. Every credential is a secret,
 * typed into a masked field, unless the source lists it as plain or gives it fixed choices, picked from a list. A
 * credential may carry a line of help shown under its field. A source with an adapter tests a connection's
 * credentials when it is added, and syncs it by fetching from the provider; one without receives what it is sent. A
 * source that brings in records of a plan feature names it, and a company without that feature cannot connect or sync it.
 *
 * @api
 */
final readonly class Source
{
    /**
     * @param  array<string, string>  $credentials  each credential's key and the label its field shows
     * @param  list<string>  $plain  the credential keys that are not secrets, such as an address, typed in plain text
     * @param  ?Adapter  $adapter  how it signs in to its provider and fetches, for a source that syncs itself
     * @param  array<string, array<string, string>>  $choices  the credential keys picked from fixed choices, each with its choices, label by value
     * @param  array<string, string>  $help  the line of help shown under a credential's field, by credential key
     * @param  ?FeatureKey  $feature  the plan feature its records need, beyond outside sources, or null for none
     */
    public function __construct(public string $key, public string $name, public string $kind, public array $credentials = [], public array $plain = [], public ?Adapter $adapter = null, public array $choices = [], public array $help = [], public ?FeatureKey $feature = null) {}

    /** Whether the company's plan has the feature its records need, if it names one. */
    public function onPlan(Tenant $tenant): bool
    {
        return $this->feature === null || $tenant->hasFeature($this->feature);
    }

    /** Whether a company adds connections to use it, each with its own credentials. */
    public function needsConnection(): bool
    {
        return $this->credentials !== [];
    }

    /** Whether the credential is a secret, masked as it is typed. */
    public function isSecret(string $key): bool
    {
        return ! in_array($key, $this->plain, true) && ! isset($this->choices[$key]);
    }

    /**
     * The values of a connection's typed credentials, which are hidden wherever the provider's words are shown. One
     * picked from fixed choices is no secret, and is left out so a word that contains it is not cut.
     *
     * @param  array<string, mixed>  $credentials
     * @return list<string>
     */
    public function hidden(array $credentials): array
    {
        return array_values(array_filter($credentials, fn ($value, $key) => is_string($value) && $value !== '' && ! isset($this->choices[$key]), ARRAY_FILTER_USE_BOTH));
    }
}
