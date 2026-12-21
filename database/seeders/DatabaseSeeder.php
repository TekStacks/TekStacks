<?php

namespace Database\Seeders;

use App\Actions\CreateTenant;
use App\Assets\Custody;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo data only. Reference data (types, makes, permissions) comes from migrations, so production never seeds.
        if (app()->isProduction()) {
            $this->command?->error('Not seeding: this creates demo tenants and test@example.com.');

            return;
        }

        // Two tenants to click between locally: acme.tekstacks.test and globex.tekstacks.test.
        // Sign in to either as test@example.com with the password "password".
        foreach (['acme' => 'Acme Corp', 'globex' => 'Globex'] as $slug => $name) {
            // Signed up verified, the way company:create does it, so packages set up the rest.
            app(CreateTenant::class)(['name' => 'Test User', 'email' => 'test@example.com', 'password' => 'password', 'company' => $name, 'subdomain' => $slug, 'verified' => true]);
        }

        app(Tenancy::class)->run(Tenant::where('slug', 'acme')->sole(), function () {
            // A little equipment and a few employees in Acme, one laptop handed out.
            $employees = Employee::factory()->count(5)->create();
            $hq = Location::named('HQ');
            Location::named('Warehouse');
            Location::named('Remote');
            foreach (['Charger', 'Dock', 'Mouse', 'Keyboard', 'Bag', 'Headset'] as $accessory) {
                Accessory::named($accessory);
            }
            $assets = Asset::factory()->count(6)->create(['location_id' => $hq->id]);

            app(Custody::class)->assign($assets->first(), $employees->first(), note: 'Seeded assignment');
        });
    }
}
