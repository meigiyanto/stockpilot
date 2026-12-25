<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'category_id' => null,
            'unit_id' => Unit::factory(),
            'sku' => Str::upper(fake()->unique()->bothify('SKU-####??')),
            'barcode' => null,
            'name' => fake()->words(3, true),
            'description' => fake()->optional()->sentence(),
            'cost_price' => fake()->randomFloat(2, 100, 100000),
            'selling_price' => fake()->randomFloat(2, 100, 150000),
            'track_inventory' => true,
            'status' => 'active',
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $tenant->id,
            'unit_id' => Unit::factory()->state(['tenant_id' => $tenant->id]),
        ]);
    }
}
