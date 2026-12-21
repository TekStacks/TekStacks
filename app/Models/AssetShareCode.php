<?php

namespace App\Models;

use App\Audit\Audited;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The permanent code printed in an equipment's QR label. Made the first time a QR
 * label is printed, never changed, and never reused: its row outlives the equipment.
 */
class AssetShareCode extends Model
{
    use Audited;

    public const UPDATED_AT = null;

    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const LENGTH = 10;

    protected $fillable = [];

    /** The code for this equipment, made now if it has none. */
    public static function for(Asset $asset): string
    {
        $existing = self::where('asset_id', $asset->getKey())->value('code');
        if ($existing) {
            return $existing;
        }

        do {
            $code = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (self::where('code', $code)->exists());

        $row = new self;
        $row->forceFill(['code' => $code, 'asset_id' => $asset->getKey()])->save();

        return $code;
    }

    /** The equipment a code points at while it is still in service, or null: unknown, deleted or disposed. */
    public static function resolve(string $code): ?Asset
    {
        if (! Str::of($code)->isMatch('/^['.self::ALPHABET.']{'.self::LENGTH.'}$/')) {
            return null;
        }
        $assetId = self::where('code', $code)->value('asset_id');
        $asset = $assetId ? Asset::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->with(['tenant', 'organization'])->find($assetId) : null;

        return $asset && ! $asset->isDisposed() && $asset->tenant ? $asset : null;
    }

    /**
     * The address printed on the label: the platform's link, which outlives a company's change of address, where
     * multi-tenancy provides one (the tenancy package), else the company's own.
     */
    public static function url(Asset $asset): string
    {
        $code = self::for($asset);

        return Route::has('qr.platform') ? route('qr.platform', $code) : $asset->tenant->url('/q/'.$code);
    }
}
