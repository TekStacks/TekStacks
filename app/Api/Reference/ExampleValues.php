<?php

namespace App\Api\Reference;

use Knuckles\Camel\Extraction\ExtractedEndpointData;
use Knuckles\Scribe\Extracting\Strategies\Strategy;

/**
 * Puts the demo company's real ids into the examples of body and query parameters (`php artisan api:reference`): a
 * docblock example written as `:location` becomes that company's first location's id, in nested examples too. Runs
 * after the docblock strategies. Only Scribe loads this.
 */
final class ExampleValues extends Strategy
{
    public function __invoke(ExtractedEndpointData $endpointData, array $settings = []): ?array
    {
        $which = ($settings['parameters'] ?? 'body') === 'query' ? $endpointData->queryParameters : $endpointData->bodyParameters;
        $ids = app(ExampleIds::class);

        $changed = [];
        foreach ($which as $name => $parameter) {
            $example = self::swap($parameter->example, $ids);
            if ($example !== $parameter->example) {
                $changed[$name] = [...$parameter->toArray(), 'example' => $example];
            }
        }

        return $changed;
    }

    private static function swap(mixed $value, ExampleIds $ids): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($v) => self::swap($v, $ids), $value);
        }
        if (is_string($value) && preg_match('/^:(\w+)$/', $value, $m) && $ids->get($m[1]) !== null) {
            return $ids->get($m[1]);
        }

        return $value;
    }
}
