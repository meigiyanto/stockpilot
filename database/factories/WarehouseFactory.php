<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\Warehouse>
 */
class WarehouseFactory extends Factory
{
    public function definition(): array
    {
        $branch = Branch::factory();

        return [
            'tenant_id' => Tenant::factory(),
            'branch_id' => $branch,
            'name' => fake()->words(2, true).' Warehouse',
            'code' => Str::upper(fake()->unique()->bothify('WH-####')),
            'address' => fake()->streetAddress(),
            'status' => 'active',
        ];
    }
}
