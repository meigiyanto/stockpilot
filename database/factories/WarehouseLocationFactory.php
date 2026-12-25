<?php

namespace Database\Factories;

use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WarehouseLocation>
 */
class WarehouseLocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'warehouse_id' => Warehouse::factory(),
            'code' => Str::upper(fake()->unique()->bothify('LOC-####')),
            'name' => fake()->words(2, true).' Location',
            'zone' => fake()->optional()->bothify('ZONE-?'),
            'aisle' => fake()->optional()->bothify('A-##'),
            'rack' => fake()->optional()->bothify('R-##'),
            'bin' => fake()->optional()->bothify('B-##'),
            'notes' => fake()->optional()->sentence(),
            'status' => 'active',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (WarehouseLocation $location): void {
            $location->tenant_id = $location->warehouse()->value('tenant_id');
        });
    }

    public function forWarehouse(Warehouse $warehouse): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $warehouse->tenant_id,
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
