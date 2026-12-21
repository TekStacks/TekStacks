<?php

namespace App\Http\Resources;

use App\Models\License;
use Illuminate\Http\Request;

/**
 * A license for a piece of software, for GET /v1/licenses: seats owned (null for unlimited) and used. Never the key,
 * nor anything that would tell whether one is stored.
 *
 * @property License $resource
 */
class LicenseResource extends PublicResource
{
    public const OBJECT = 'license';

    public const WITH = ['software', 'vendor'];

    public const COUNTS = ['assignments'];

    protected function fields(Request $request): array
    {
        $license = $this->resource;

        return [
            'software' => $this->stub('software'),
            'name' => $license->name,
            'kind' => $license->kind,
            'seats' => $license->seats,
            'seats_used' => $this->counted('assignments'),
            'vendor' => $this->stub('vendor'),
            'order_number' => $license->order_number,
            'purchased_on' => $this->date($license->purchased_on),
            'term' => $license->term,
            'expires_on' => $this->date($license->expires_on),
            'auto_renew' => (bool) $license->auto_renew,
            'cost' => $license->cost,
            'status' => $license->status,
            'notes' => $license->notes,
        ];
    }
}
