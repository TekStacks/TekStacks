<?php

use App\Api\Reference\ApiRouteMatcher;
use App\Api\Reference\ExampleValues;
use App\Api\Reference\ResourceResponses;
use App\Api\Reference\UrlParameters;
use App\Console\Commands\ApiReference;
use Knuckles\Scribe\Config\AuthIn;
use Knuckles\Scribe\Extracting\Strategies;

/*
| Scribe is a dev dependency: production installs without it, so this file returns nothing there.
*/

if (! class_exists(Strategies\Strategy::class)) {
    return [];
}

return [
    'title' => 'TekStacks API reference',

    'description' => 'Read and write what a company keeps in TekStacks: equipment, people, services, software, network, documentation, files, checklists, changes and tasks.',

    'intro_text' => <<<'INTRO'
        Every request goes to `https://api.tekstacks.com/v1` with a company token. The token decides which company, and
        what it may reach: its permissions, its client for an MSP, and the company's plan.

        Records are addressed by their ids (`ast_...`, `emp_...`), in paths and in bodies. Bodies are JSON; a field the
        endpoint does not take is refused rather than ignored. There is no DELETE: taking a seat back, disconnecting a
        cable or unracking equipment are actions of their own.

        **Lists** are sorted by id and come a page at a time: `?limit=` up to 100 (25 by default). The answer carries
        `has_more`, and `links.next`, which repeats your query with `starting_after` set to the page's last id: follow it
        until it is null. `ending_before` with a page's first id goes back. An id that is not in the list is refused with
        422. Every list takes `?updated_since=` (ISO 8601) to fetch only what changed, for syncing.

        **Errors** are JSON with a `message`: 400 a body that is not a JSON object, 401 the token, 403 a permission or
        the plan (the message names which), 404 not found or not yours (the same answer for both), 409 the record's
        state ("This equipment is disposed."), 422 validation with `errors` by field, 429 more than 120 requests a minute.

        Creates take an `Idempotency-Key` header: a repeat answers with the first result. Creates replay for
        24 hours, an upload request for an hour.

        The examples come from the demo company, Summit IT.

        <aside>Never the Vault, license keys, share links, users or the company's setup: those stay in the app.</aside>
        INTRO,

    'base_url' => ApiReference::BASE_URL,

    // Every v1 route where the API lives, on its own host or under /api on one host, named as the API names it.
    'routeMatcher' => ApiRouteMatcher::class,

    'routes' => [
        [
            'match' => [
                'prefixes' => ['v1/*'],
            ],
            'include' => [],
            'exclude' => [],
        ],
    ],

    'type' => 'static',

    'theme' => 'default',

    'static' => [
        'output_path' => 'resources/api-reference',
    ],

    'laravel' => [
        'add_routes' => false,
        'docs_url' => '/docs',
        'assets_directory' => null,
        'middleware' => [],
    ],

    'external' => [
        'html_attributes' => [],
    ],

    'try_it_out' => [
        'enabled' => true,
        'base_url' => null,
        'use_csrf' => false,
        'csrf_url' => '/sanctum/csrf-cookie',
    ],

    'auth' => [
        'enabled' => true,
        'default' => true,
        'in' => AuthIn::BEARER->value,
        'name' => 'Authorization',
        'use_value' => null,
        'placeholder' => 'tks_YOUR_COMPANY_TOKEN',
        'extra_info' => 'A company token: an Admin makes one in TekStacks under Administration, API tokens, with the permissions it needs, for all clients or one, and copies it once. It starts with `tks_`.',
    ],

    'example_languages' => [
        'bash',
        'javascript',
        'php',
        'python',
    ],

    'postman' => [
        'enabled' => true,
        'overrides' => [],
    ],

    'openapi' => [
        'enabled' => true,
        'version' => '3.0.3',
        'overrides' => [],
        'generators' => [],
    ],

    'groups' => [
        'default' => 'Reference lists',
        'order' => [
            'Your token',
            'Assets' => ['Equipment', 'Warranty contracts'],
            'Documentation' => ['Spaces', 'Documentation', 'Links', 'Change management', 'Files'],
            'Infrastructure' => ['Racks', 'Ports, cables and power', 'Network', 'Clusters and virtual machines'],
            'Software and renewals' => ['Renewals', 'Services', 'Software'],
            'People and access' => ['Employees', 'Checklists'],
            'Tasks',
            'Imports' => ['Incoming updates'],
            'Reference lists',
            'Batch',
        ],
    ],

    'logo' => false,

    'last_updated' => 'Last updated: {date:F j, Y}',

    'examples' => [
        'faker_seed' => 1234,
        'models_source' => ['databaseFirst'],
    ],

    // Parameters come from docblock tags only: the controllers' inline validation is partial and would mislead.
    'strategies' => [
        'metadata' => [
            Strategies\Metadata\GetFromDocBlocks::class,
            Strategies\Metadata\GetFromMetadataAttributes::class,
        ],
        'headers' => [
            Strategies\Headers\GetFromHeaderAttribute::class,
            Strategies\Headers\GetFromHeaderTag::class,
            Strategies\StaticData::withSettings(data: [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ]),
        ],
        'urlParameters' => [
            UrlParameters::class,
        ],
        'queryParameters' => [
            Strategies\QueryParameters\GetFromQueryParamAttribute::class,
            Strategies\QueryParameters\GetFromQueryParamTag::class,
            ExampleValues::wrapWithSettings(otherSettings: ['parameters' => 'query']),
        ],
        'bodyParameters' => [
            Strategies\BodyParameters\GetFromBodyParamAttribute::class,
            Strategies\BodyParameters\GetFromBodyParamTag::class,
            ExampleValues::wrapWithSettings(otherSettings: ['parameters' => 'body']),
        ],
        'responses' => [
            Strategies\Responses\UseResponseAttributes::class,
            ResourceResponses::class,
            Strategies\Responses\UseResponseTag::class,
            Strategies\Responses\UseResponseFileTag::class,
        ],
        'responseFields' => [
            // Not the tag strategy: it reads @apiResource in Scribe's own format, which ResourceResponses replaces.
            Strategies\ResponseFields\GetFromResponseFieldAttribute::class,
        ],
    ],

    'database_connections_to_transact' => [config('database.default')],

    'fractal' => [
        'serializer' => null,
    ],
];
