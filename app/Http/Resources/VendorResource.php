<?php

namespace App\Http\Resources;

use App\Models\Vendor;
use App\Models\VendorContact;
use Illuminate\Http\Request;

/**
 * A vendor, for /v1/vendors: what it provides, the company's account number, its website and address, notes, its
 * contacts (each with a type, an optional name, labeled phone numbers and email addresses, and notes) and custom field
 * values by key.
 *
 * @property Vendor $resource
 */
class VendorResource extends PublicResource
{
    public const OBJECT = 'vendor';

    public const WITH = ['contacts'];

    protected function fields(Request $request): array
    {
        $vendor = $this->resource;

        return [
            'name' => $vendor->name,
            'provides' => $vendor->provides,
            'account_number' => $vendor->account_number,
            'website' => $vendor->website,
            'address' => $vendor->address,
            'notes' => $vendor->notes,
            'contacts' => collect($this->related('contacts'))->map(fn (VendorContact $c) => [
                'id' => $c->public_id,
                'type' => $c->type,
                'label' => $c->label,
                'name' => $c->name,
                'phones' => array_map(fn (array $p) => ['label' => $p['label'] ?? null, 'number' => $p['number'] ?? null], $c->phones ?? []),
                'emails' => array_map(fn (array $e) => ['label' => $e['label'] ?? null, 'address' => $e['address'] ?? null], $c->emails ?? []),
                'notes' => $c->notes,
            ])->values()->all(),
            'custom' => (object) ($vendor->custom ?? []),
            'archived_at' => $this->time($vendor->archived_at),
        ];
    }
}
