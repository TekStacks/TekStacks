<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Manufacturer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates an asset in the current tenant's current organization, so call it
 * inside Tenancy::run().
 *
 * @extends Factory<Asset>
 */
class AssetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'asset_type_id' => fn () => AssetType::whereNull('tenant_id')->where('key', 'laptop')->value('id'),
            'manufacturer_id' => fn () => Manufacturer::whereNull('tenant_id')->inRandomOrder()->value('id'),
            'model' => fake()->bothify('Model ##??'),
            'serial_number' => fake()->unique()->bothify('SN-########'),
            'asset_tag' => fake()->unique()->numerify('IT-#####'),
        ];
    }
}
