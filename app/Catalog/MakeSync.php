<?php

namespace App\Catalog;

use App\Audit\Audit;
use App\Models\DeviceModel;
use App\Models\Manufacturer;
use App\Models\Tenant;
use App\Support\PublicId;
use App\Tenancy\SharedOrTenantScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps the built-in makes in step with the device library: every maker in the library is a built-in make, named as the
 * library names it unless a built-in already covers it ("Asus" and the library's "ASUS" compare the same). A make a
 * company added itself that is now built in is folded into the built-in one: its equipment moves over and the company's
 * copy goes, so nobody picks between two TP-Links.
 */
class MakeSync
{
    /** @return array{added: int, folded: int} */
    public function run(): array
    {
        $done = ['added' => 0, 'folded' => 0];
        $builtIn = Manufacturer::withoutGlobalScope(SharedOrTenantScope::class)->whereNull('tenant_id')->get()->keyBy(fn (Manufacturer $m) => ModelMatch::key($m->name));

        foreach (DeviceModel::query()->distinct()->pluck('make') as $make) {
            $key = ModelMatch::key($make);
            if ($key === '' || $builtIn->has($key)) {
                continue;
            }
            // Built-in rows are written directly: the model refuses them outside migrations, and this sync is the
            // library import's own job of the same kind.
            $id = DB::table('manufacturers')->insertGetId(['tenant_id' => null, 'name' => Str::limit($make, 80, ''), 'key' => $this->uniqueKey($key),
                'public_id' => PublicId::generateUnique(Manufacturer::class, 'mfr'), 'created_at' => now(), 'updated_at' => now()]);
            $builtIn->put($key, Manufacturer::withoutGlobalScope(SharedOrTenantScope::class)->find($id));
            $done['added']++;
        }

        foreach (Manufacturer::withoutGlobalScope(SharedOrTenantScope::class)->whereNotNull('tenant_id')->get() as $own) {
            $match = $builtIn->get(ModelMatch::key($own->name));
            if (! $match) {
                continue;
            }
            DB::transaction(function () use ($own, $match) {
                DB::table('assets')->where('manufacturer_id', $own->id)->update(['manufacturer_id' => $match->id]);
                DB::table('manufacturers')->where('id', $own->id)->delete();
            });
            Audit::record('catalog', 'make_folded', null, ['company' => Tenant::whereKey($own->tenant_id)->value('name'), 'make' => $own->name, 'into' => $match->name]);
            $done['folded']++;
        }

        return $done;
    }

    private function uniqueKey(string $key): string
    {
        $key = Str::limit($key, 40, '');
        $candidate = $key;
        for ($n = 2; Manufacturer::withoutGlobalScope(SharedOrTenantScope::class)->whereNull('tenant_id')->where('key', $candidate)->exists(); $n++) {
            $candidate = Str::limit($key, 36, '').$n;
        }

        return $candidate;
    }
}
