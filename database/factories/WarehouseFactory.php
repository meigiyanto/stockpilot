<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'tenant_id' => null,
            'name' => fake()->words(2, true).' Warehouse',
            'code' => Str::upper(fake()->unique()->bothify('WH-####')),
            'address' => fake()->streetAddress(),
            'status' => 'active',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Warehouse $warehouse): void {
            $warehouse->tenant_id = $warehouse->branch()->value('tenant_id');
        });
    }

    public function forBranch(Branch $branch): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $branch->tenant_id,
            'branch_id' => $branch->id,
        ]);
    }
}
