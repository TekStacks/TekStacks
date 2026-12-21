<?php

namespace App\Http\Resources;

use App\Renewals\Renewals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * A date someone has to act on, for GET /v1/renewals: a warranty or end of life, a loaner due back, a license or a
 * service expiring. Not a record of its own, so it has no id or times; `record` is the stub of what it is about. Read
 * from App\Renewals\Renewals, as the Renewals calendar is.
 *
 * @property array{date: Carbon, kind: string, title: string, detail: ?string, record: ?Model} $resource
 */
class RenewalResource extends PublicResource
{
    public const OBJECT = 'renewal';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return $this->guard(['object' => static::OBJECT, ...$this->fields($request)]);
    }

    protected function fields(Request $request): array
    {
        $entry = $this->resource;

        return [
            'date' => $entry['date']->format('Y-m-d'),
            'kind' => $entry['kind'],
            'kind_label' => Renewals::KINDS[$entry['kind']] ?? $entry['kind'],
            'title' => $entry['title'],
            'detail' => $entry['detail'],
            'record' => $entry['record'] === null ? null : self::stubFor($entry['record']),
        ];
    }
}
