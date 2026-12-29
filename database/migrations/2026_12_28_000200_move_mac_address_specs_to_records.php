<?php

use App\Assets\AssetStatus;
use App\Assets\MacAddress;
use App\Audit\Audit;
use App\Models\Asset;
use App\Models\AssetMacAddress;
use App\Models\Tenant;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Each MAC address stored in equipment's specs becomes a MAC record and leaves the specs. One that is not a MAC, or one
 * older equipment of the same client already has, is appended to the notes as "Former MAC address: ...". Saved
 * through the models, so the audit log records each; equipment its model refuses to save as it is (disposed, or
 * holding specs its type no longer has) is updated in place and its entry recorded the same way. Equipment with no stored MAC is left alone, so running it
 * twice writes nothing more.
 */
return new class extends Migration
{
    public function up(): void
    {
        Tenant::query()->lazyById()->each(fn (Tenant $tenant) => app(Tenancy::class)->run($tenant, function () {
            Asset::withoutGlobalScope(OrganizationScope::class)->where('specs', 'like', '%"mac_address"%')->lazyById()->each(function (Asset $asset) {
                $specs = $asset->specs ?? [];
                if (! array_key_exists('mac_address', $specs)) {
                    return;
                }
                $stored = trim((string) $specs['mac_address']);
                unset($specs['mac_address']);
                $digits = MacAddress::digits($stored);
                $taken = $digits !== null && AssetMacAddress::withoutGlobalScope(OrganizationScope::class)
                    ->where('organization_id', $asset->organization_id)->where('address', $digits)->exists();
                $notes = $asset->notes;
                if ($digits !== null && ! $taken) {
                    (new AssetMacAddress)->forceFill(['asset_id' => $asset->getKey(), 'organization_id' => $asset->organization_id, 'address' => $digits])->save();
                } elseif ($stored !== '') {
                    $notes = trim($notes."\nFormer MAC address: ".($digits === null ? $stored : MacAddress::format($digits)));
                }

                $inPlace = $asset->status === AssetStatus::Disposed;
                if (! $inPlace) {
                    try {
                        $asset->forceFill(['specs' => $specs ?: null, 'notes' => $notes])->save();
                    } catch (ValidationException) {
                        $inPlace = true;
                    }
                }
                if ($inPlace) {
                    DB::table('assets')->where('id', $asset->getKey())->update(['specs' => $specs ? json_encode($specs) : null, 'notes' => $notes]);
                    Audit::record('asset', 'updated', $asset, ['old' => ['specs' => $asset->getOriginal('specs'), 'notes' => $asset->getOriginal('notes')],
                        'attributes' => ['specs' => $specs ?: null, 'notes' => $notes]]);
                }
            });
        }));
    }

    /** The specs are not put back: the MAC records are kept. */
    public function down(): void {}
};
