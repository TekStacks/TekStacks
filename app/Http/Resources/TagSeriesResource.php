<?php

namespace App\Http\Resources;

use App\Models\AssetTagSeries;
use Illuminate\Http\Request;

/**
 * An asset tag series, for GET /v1/tag-series (read only), so a create can name the series a tag comes from.
 *
 * @property AssetTagSeries $resource
 */
class TagSeriesResource extends PublicResource
{
    public const OBJECT = 'tag_series';

    public const WITH = ['defaultFor'];

    protected function fields(Request $request): array
    {
        $series = $this->resource;

        return [
            'name' => $series->name,
            'kind' => $series->kind,
            'prefix' => $series->prefix,
            'suffix' => $series->suffix,
            'padding' => $series->padding,
            'range' => ['start' => $series->start_number, 'end' => $series->end_number],
            'default_holder' => $this->person('defaultFor'),
            'archived_at' => $this->time($series->archived_at),
        ];
    }
}
