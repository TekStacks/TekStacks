<?php

namespace App\Api\Reference;

use App\Http\Resources\PublicResource;
use App\Http\Resources\RequestActor;
use App\Models\ApiToken;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Knuckles\Camel\Extraction\ExtractedEndpointData;
use Knuckles\Scribe\Extracting\RouteDocBlocker;
use Knuckles\Scribe\Extracting\Strategies\Strategy;
use Knuckles\Scribe\Tools\Utils;
use LogicException;
use ReflectionClass;

/**
 * An endpoint's example response from its `@apiResource` or `@apiResourceCollection` tag, rendered from the demo
 * company's own records through the resource, exactly as the API sends them (`php artisan api:reference`). Takes the
 * place of Scribe's own UseApiResourceTags, which makes models from factories and would leave the resources' relations
 * unloaded. The model is the resource's `@property ... $resource`; a record named in the URL is the one shown. A list
 * shows a page of two, or two records with no paging when the tag ends with `unpaged`. Fields a
 * permission hides are shown, as for a token holding every permission. Only Scribe loads this.
 */
final class ResourceResponses extends Strategy
{
    public function __invoke(ExtractedEndpointData $endpointData, array $settings = []): ?array
    {
        $tags = RouteDocBlocker::getDocBlocksFromRoute($endpointData->route)['method']->getTags();
        $tag = Utils::filterDocBlockTags($tags, 'apiresource', 'apiresourcecollection')[0] ?? null;
        if ($tag === null) {
            return null;
        }

        preg_match('/^(\d{3})?\s*(\S+)(\s+unpaged)?/', trim($tag->getContent()), $m);
        $status = (int) ($m[1] ?: 200);
        /** @var class-string<PublicResource> $resource */
        $resource = ltrim($m[2], '\\');
        $collection = strtolower($tag->getName()) === 'apiresourcecollection';
        $paged = $collection && empty($m[3]);
        $model = self::modelOf($resource);
        $additional = [];
        foreach (Utils::filterDocBlockTags($tags, 'apiresourceadditional') as $extra) {
            $additional = array_merge_recursive($additional, json_decode(trim($extra->getContent()), true, flags: JSON_THROW_ON_ERROR));
        }

        $request = Request::create('https://api.tekstacks.com/'.Utils::getUrlWithBoundParameters($endpointData->uri, $endpointData->cleanUrlParameters));
        $everything = (new ApiToken(['name' => 'Example']))->forceFill(['permissions' => ApiToken::PERMISSIONS]);
        $request->attributes->set(RequestActor::ATTRIBUTE, $everything);
        $previous = app('request');
        app()->instance('request', $request);

        try {
            if ($collection) {
                // A page of two, as a list answers: has_more and the next page's link from the last id.
                $rows = $model::query()->orderBy((new $model)->qualifyColumn($paged ? 'public_id' : 'id'))->limit(3)->get();
                $more = $rows->count() > 2;
                $rows = $rows->take(2)->values();
                $resource::load($rows);
                $paging = $paged ? ['has_more' => $more, 'links' => [
                    'next' => $more ? $request->url().'?limit=2&starting_after='.$rows->last()->getAttribute('public_id') : null, 'prev' => null,
                ]] : [];
                $json = $resource::collection($rows)->additional([...$paging, ...$additional])->response($request)->getContent();
            } else {
                $record = $this->named($model, $endpointData) ?? $model::query()->orderBy('id')->first();
                if ($record === null) {
                    // The demo company has none: the endpoint's @response tag, if it has one, is the example.
                    return null;
                }
                $resource::load(new Collection([$record]));
                $json = (new $resource($record))->additional($additional)->response($request)->getContent();
            }
        } finally {
            app()->instance('request', $previous);
        }

        return [['status' => $status, 'description' => '', 'content' => $json]];
    }

    /** The record of this model that the endpoint's URL names, when it names one. */
    private function named(string $model, ExtractedEndpointData $endpointData): ?Model
    {
        $prefix = $model::PUBLIC_ID_PREFIX.'_';
        foreach ($endpointData->cleanUrlParameters as $value) {
            if (is_string($value) && str_starts_with($value, $prefix)) {
                return $model::query()->where('public_id', $value)->first();
            }
        }

        return null;
    }

    /** @return class-string<Model> from the resource's `@property Model $resource` */
    private static function modelOf(string $resource): string
    {
        $doc = (string) (new ReflectionClass($resource))->getDocComment();
        // Without one (the shared list entry resources), the model the resource is named after.
        $name = preg_match('/@property\s+\\\\?([\w\\\\]+)\s+\$resource/', $doc, $m) ? $m[1] : substr(class_basename($resource), 0, -strlen('Resource'));
        $class = str_contains($name, '\\') ? $name : 'App\\Models\\'.$name;

        return class_exists($class) ? $class : throw new LogicException("{$resource} names {$class}, which does not exist.");
    }
}
