<?php

use App\Assets\CustomFields;
use App\Assets\FieldKind;
use App\Models\AssetField;
use App\Models\Location;
use App\Models\Tenant;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each company with a location whose branch manager is set gets an Employee field named Branch manager on locations,
 * numbered when it already has a location field by that name, and each of those locations names its manager in it. The
 * built in column is then dropped. Saved through the models, so the audit log records each change.
 */
return new class extends Migration
{
    public function up(): void
    {
        // All companies or none, so a run that fails can be run again.
        DB::transaction(fn () => Tenant::query()->lazyById()->each(fn (Tenant $tenant) => app(Tenancy::class)->run($tenant, function () use ($tenant) {
            $managers = DB::table('locations')->join('employees', fn ($join) => $join->on('employees.id', '=', 'locations.manager_employee_id')
                ->on('employees.organization_id', '=', 'locations.organization_id'))
                ->where('locations.tenant_id', $tenant->getKey())->pluck('employees.public_id', 'locations.id');
            if ($managers->isEmpty()) {
                return;
            }
            $field = AssetField::create(['label' => CustomFields::freeLabel('location', 'Branch manager'), 'kind' => FieldKind::Employee->value, 'applies_to' => 'location']);
            Location::withoutGlobalScope(OrganizationScope::class)->whereNotNull('manager_employee_id')->lazyById()
                ->filter(fn (Location $location) => $managers->has($location->getKey()))
                ->each(fn (Location $location) => $location->update(['custom' => [...($location->custom ?? []), $field->key => $managers[$location->getKey()]]]));
        })));

        Schema::table('locations', fn (Blueprint $table) => $table->dropConstrainedForeignId('manager_employee_id'));
    }

    /** The column comes back empty: the Employee fields keep the people. */
    public function down(): void
    {
        Schema::table('locations', fn (Blueprint $table) => $table->foreignId('manager_employee_id')->nullable()->after('country')->constrained('employees')->nullOnDelete());
    }
};
