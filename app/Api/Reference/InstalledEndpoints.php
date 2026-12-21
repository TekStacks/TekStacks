<?php

namespace App\Api\Reference;

use App\Api\ApiHost;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route as Router;
use RuntimeException;
use Throwable;

/**
 * The v1 endpoints this install has, against those the built API reference documents. The reference documents the
 * routes of the install that built it. An install missing some of them serves the reference without the endpoints it
 * does not have: from the OpenAPI file, the Postman collection and the page. With every one installed the files are
 * served as built.
 */
final class InstalledEndpoints
{
    /** The file beside the built reference listing the endpoints it documents, one per line (`php artisan api:reference`). */
    public const MANIFEST = 'endpoints.txt';

    private const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /** @param  list<string>  $endpoints  'GET v1/assets/{asset}' */
    public function __construct(private readonly array $endpoints) {}

    /** The v1 endpoints this install has. */
    public static function fromRoutes(): self
    {
        $endpoints = [];
        foreach (Router::getRoutes()->getRoutes() as $route) {
            $uri = ApiHost::uriOf($route);
            if ($uri === null || ! str_starts_with($uri, 'v1/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $endpoints[] = "{$method} {$uri}";
            }
        }

        return new self(array_values(array_unique($endpoints)));
    }

    /** The endpoints, sorted, as the manifest lists them. */
    public function manifest(): string
    {
        $endpoints = $this->endpoints;
        sort($endpoints);

        return implode("\n", $endpoints)."\n";
    }

    /** Whether this install has every endpoint the reference in $folder documents, so its files need no filter. */
    public function hasAll(string $folder): bool
    {
        $listed = @file($folder.'/'.self::MANIFEST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return $listed !== false && array_diff($listed, $this->endpoints) === [];
    }

    /**
     * The reference file ('index.html', 'openapi.yaml', 'collection.json') as this install serves it: as built when the
     * install has every endpoint, else filtered once per file and set of routes and cached for a week. A filter that
     * fails is reported and the file is served as built, cached too since it would fail the same way: a page with
     * endpoints too many beats an empty one.
     */
    public function serve(string $file): string
    {
        if ($this->hasAll(dirname($file))) {
            return (string) file_get_contents($file);
        }

        $key = 'api-reference:'.md5($file.'|'.filemtime($file).'|'.filesize($file).'|'.$this->manifest());

        return Cache::remember($key, now()->addWeek(), function () use ($file): string {
            $content = (string) file_get_contents($file);

            try {
                return $this->filter(strtolower(pathinfo($file, PATHINFO_EXTENSION)), $content);
            } catch (Throwable $e) {
                report($e);

                return $content;
            }
        });
    }

    /** The reference file's content without the missing endpoints. */
    public function filter(string $extension, string $content): string
    {
        return match ($extension) {
            'yaml' => $this->yaml($content),
            'json' => $this->json($content),
            'html' => $this->html($content),
            default => $content,
        };
    }

    private function has(string $method, string $uri): bool
    {
        return in_array(strtoupper($method).' '.$uri, $this->endpoints, true);
    }

    /** Each path under `paths:` keeps the operations this install has, and goes when it has none. */
    private function yaml(string $content): string
    {
        $lines = explode("\n", $content);
        $out = [];
        $inPaths = false;
        for ($i = 0, $count = count($lines); $i < $count; $i++) {
            $line = $lines[$i];
            if ($line !== '' && $line[0] !== ' ') {
                $inPaths = $line === 'paths:';
            } elseif ($inPaths && self::matches("/^  '?\\/([^':]+)'?:$/", $line, $m)) {
                $block = [];
                while ($i + 1 < $count && str_starts_with($lines[$i + 1], '    ')) {
                    $block[] = $lines[++$i];
                }
                array_push($out, ...$this->yamlPath($m[1], $line, $block));

                continue;
            }
            $out[] = $line;
        }

        return implode("\n", $out);
    }

    /**
     * @param  list<string>  $block
     * @return list<string>
     */
    private function yamlPath(string $uri, string $heading, array $block): array
    {
        $parts = [];
        foreach ($block as $line) {
            if (self::matches('/^    ([a-z]+):/', $line, $m) || $parts === []) {
                $parts[] = ['key' => $m[1] ?? '', 'lines' => []];
            }
            $parts[array_key_last($parts)]['lines'][] = $line;
        }

        $kept = array_filter($parts, fn (array $part) => ! in_array($part['key'], self::METHODS, true) || $this->has($part['key'], $uri));
        $operations = array_filter($kept, fn (array $part) => in_array($part['key'], self::METHODS, true));

        return $operations === [] ? [] : [$heading, ...array_merge(...array_column($kept, 'lines'))];
    }

    /** The collection's requests, in folders at any depth; a folder left empty goes too. */
    private function json(string $content): string
    {
        $collection = json_decode($content);
        if (! is_object($collection) || ! isset($collection->item)) {
            return $content;
        }

        $removed = false;
        $collection->item = $this->items($collection->item, $removed);

        return $removed ? json_encode($collection, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) : $content;
    }

    /**
     * @param  list<object>  $items
     * @return list<object>
     */
    private function items(array $items, bool &$removed): array
    {
        $kept = [];
        foreach ($items as $item) {
            if (isset($item->item)) {
                $item->item = $this->items($item->item, $removed);
                if ($item->item === []) {
                    $removed = true;

                    continue;
                }
            } elseif (isset($item->request) && ! $this->has($item->request->method, preg_replace('/:([A-Za-z_]+)/', '{$1}', $item->request->url->path) ?? throw self::failed())) {
                $removed = true;

                continue;
            }
            $kept[] = $item;
        }

        return $kept;
    }

    /** The page's sections and table of contents entries for the endpoints this install lacks. */
    private function html(string $content): string
    {
        $ids = array_map(fn (string $endpoint) => self::scribeId($endpoint), $this->endpoints);
        if (preg_match_all('/<h2 id="[a-z0-9-]+-((?:GET|POST|PUT|PATCH|DELETE)v1-[^"]*)">/', $content, $m) === false) {
            throw self::failed();
        }

        foreach (array_diff(array_unique($m[1]), $ids) as $missing) {
            $id = '[a-z0-9-]+-'.preg_quote($missing, '#');
            $content = preg_replace('#\s*<li class="tocify-item level-2" data-unique="'.$id.'">.*?</li>#s', '', $content) ?? throw self::failed();
            $content = preg_replace('#\s*<h2 id="'.$id.'">.*?(?=\s*<h[12] |\s*</div>\s*<div class="dark-box">)#s', '', $content) ?? throw self::failed();
        }

        return $content;
    }

    /** @param  array<int, string>|null  $m */
    private static function matches(string $pattern, string $subject, ?array &$m): bool
    {
        $result = preg_match($pattern, $subject, $m);

        return $result === false ? throw self::failed() : $result === 1;
    }

    /** PHP's regex functions answer null or false on failure, a backtrack limit hit on a large page for one. */
    private static function failed(): RuntimeException
    {
        return new RuntimeException('The API reference could not be filtered: '.preg_last_error_msg());
    }

    /** Scribe's id for an endpoint: 'GET v1/locations/{location}' is GETv1-locations--location-. */
    private static function scribeId(string $endpoint): string
    {
        [$method, $uri] = explode(' ', $endpoint, 2);

        return $method.str_replace(['/', '?', '{', '}', ':', '\\', '+', '|', '.'], '-', $uri);
    }
}
