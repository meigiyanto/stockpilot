<?php

namespace App\Services;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    private const REASONS = ['receipt', 'sale', 'purchase_return', 'sales_return', 'adjustment', 'transfer'];

    public function receive(Tenant $tenant, Product $product, Warehouse $warehouse, float $quantity, User $actor, string $reason = 'receipt', ?float $unitCost = null, ?string $reference = null, ?string $notes = null, ?WarehouseLocation $location = null): StockMovement
    {
        return $this->record($tenant, $product, $warehouse, $location, 'in', $quantity, $actor, $reason, $unitCost, $reference, $notes);
    }

    public function issue(Tenant $tenant, Product $product, Warehouse $warehouse, float $quantity, User $actor, string $reason = 'sale', ?string $reference = null, ?string $notes = null, ?WarehouseLocation $location = null): StockMovement
    {
        return $this->record($tenant, $product, $warehouse, $location, 'out', $quantity, $actor, $reason, null, $reference, $notes);
    }

    private function record(Tenant $tenant, Product $product, Warehouse $warehouse, ?WarehouseLocation $location, string $direction, float $quantity, User $actor, string $reason, ?float $unitCost, ?string $reference, ?string $notes): StockMovement
    {
        if (! is_finite($quantity) || $quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero.']);
        }

        if ($unitCost !== null && (! is_finite($unitCost) || $unitCost < 0)) {
            throw ValidationException::withMessages(['unit_cost' => 'Unit cost must be zero or greater.']);
        }

        if (! in_array($reason, self::REASONS, true)) {
            throw ValidationException::withMessages(['reason' => 'The selected movement reason is invalid.']);
        }

        abort_unless(
            (int) $product->tenant_id === (int) $tenant->id
            && (int) $warehouse->tenant_id === (int) $tenant->id,
            404,
        );

        if (! $product->track_inventory) {
            throw ValidationException::withMessages(['product_id' => 'Inventory tracking is disabled for this product.']);
        }

        abort_unless($tenant->users()->whereKey($actor->id)->exists(), 403);

        return DB::transaction(function () use ($tenant, $product, $warehouse, $location, $direction, $quantity, $actor, $reason, $unitCost, $reference, $notes): StockMovement {
            $lockedWarehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();

            if ($direction === 'in' && $lockedWarehouse->status !== 'active') {
                throw ValidationException::withMessages(['warehouse_id' => 'Stock cannot be received into an inactive warehouse.']);
            }

            if ($location === null) {
                $location = $warehouse->locations()->firstOrCreate(
                    ['code' => 'DEFAULT'],
                    ['tenant_id' => $tenant->id, 'name' => 'Default storage location', 'status' => 'active'],
                );
            }

            $location = WarehouseLocation::query()
                ->whereKey($location->id)
                ->where('tenant_id', $tenant->id)
                ->where('warehouse_id', $warehouse->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($location->status !== 'active') {
                throw ValidationException::withMessages(['location_id' => 'The selected storage location is inactive.']);
            }

            $stock = InventoryStock::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'product_id' => $product->id,
                    'warehouse_id' => $warehouse->id,
                    'location_id' => $location->id,
                ],
                ['quantity' => 0],
            );

            $stock = InventoryStock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $before = (float) $stock->quantity;
            $after = $direction === 'in' ? $before + $quantity : $before - $quantity;

            if ($after < 0) {
                throw ValidationException::withMessages(['quantity' => 'Insufficient stock at the selected location.']);
            }

            $stock->update(['quantity' => $after]);

            return StockMovement::query()->create([
                'tenant_id' => $tenant->id,
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
                'created_by' => $actor->id,
                'direction' => $direction,
                'reason' => $reason,
                'quantity' => $quantity,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'unit_cost' => $unitCost,
                'reference' => $reference,
                'notes' => $notes,
            ]);
        });
    }
}
