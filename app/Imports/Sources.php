<?php

namespace App\Imports;

use App\Features\Feature;
use App\Imports\Adapters\DigiCert;
use InvalidArgumentException;

/**
 * Every source that can hand rows to the intake: the core's spreadsheet and DigiCert, then those packages add from their
 * service provider's boot():
 *
 *     $this->app->make(Sources::class)->add(new Source('intune', 'Intune', 'sync'));
 *
 * @api
 */
final class Sources
{
    /** @var array<string, Source> */
    private array $sources;

    public function __construct()
    {
        $this->sources = [
            'spreadsheet' => new Source('spreadsheet', 'Spreadsheet', 'file'),
            'digicert' => new Source('digicert', 'DigiCert', 'sync', ['region' => 'Region', 'api_key' => 'API key'], adapter: new DigiCert,
                choices: ['region' => ['us' => 'US', 'eu' => 'Europe']],
                help: ['region' => 'Europe for an account that signs in to CertCentral Europe, US for the rest.',
                    'api_key' => 'Made in CertCentral under Automation, API Keys. A View Only key is enough: TekStacks only reads.'],
                feature: Feature::Services),
        ];
    }

    public function add(Source $source): static
    {
        $this->sources[$source->key] = $source;

        return $this;
    }

    /** @throws InvalidArgumentException when no source has the key */
    public function get(string $key): Source
    {
        return $this->sources[$key] ?? throw new InvalidArgumentException("{$key} is not a source.");
    }

    /** @return array<string, Source> */
    public function all(): array
    {
        return $this->sources;
    }
}
