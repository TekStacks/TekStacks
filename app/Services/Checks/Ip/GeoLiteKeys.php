<?php

namespace App\Services\Checks\Ip;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\GeoLiteKey;
use App\Writes\Authorize;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** The company's own GeoLite2 account for IP lookup's location: saved or removed, each needing settings.manage. */
final class GeoLiteKeys
{
    /**
     * Saves the account. A license key left blank keeps the saved one; the first save needs one.
     *
     * @param  array<string, mixed>  $data  account_id and license_key
     *
     * @throws ValidationException when the account ID is not digits or no license key is saved or given
     */
    public function save(?Actor $actor, array $data): GeoLiteKey
    {
        Authorize::to($actor, 'settings.manage');
        $key = GeoLiteKey::query()->first() ?? new GeoLiteKey;
        $data = ['account_id' => trim((string) ($data['account_id'] ?? '')), 'license_key' => trim((string) ($data['license_key'] ?? ''))];
        Validator::make($data, [
            'account_id' => ['required', 'regex:/^\d{1,20}$/'],
            'license_key' => [$key->exists ? 'nullable' : 'required', 'string', 'max:255'],
        ], [
            'account_id.regex' => 'The account ID is the number MaxMind shows on your account page.',
            'license_key.required' => 'Enter a license key from your MaxMind account.',
        ])->validate();

        $key->account_id = $data['account_id'];
        $replaced = $key->exists && $data['license_key'] !== '' && $data['license_key'] !== $key->license_key;
        if ($data['license_key'] !== '') {
            $key->license_key = $data['license_key'];
        }
        $key->save();
        // The key is hidden from the model's own audit entry, so its replacement is recorded without its value.
        if ($replaced) {
            Audit::record('geo_lite_key', 'license_key_replaced', $key);
        }

        return $key;
    }

    /** Deletes the account from TekStacks, so IP lookup shows no location. */
    public function remove(?Actor $actor): void
    {
        Authorize::to($actor, 'settings.manage');

        GeoLiteKey::query()->first()?->delete();
    }
}
