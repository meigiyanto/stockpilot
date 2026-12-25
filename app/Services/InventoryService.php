<?php

namespace App\\Services;

use App\\Models\\InventoryStock;
use App\\Models\\Product;
use App\\Models\\StockMovement;
use App\\Models\\Tenant;
use App\\Models\\User;
use App\\Models\\Warehouse;
use App\\Models\\WarehouseLocation;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;

class InventoryService
{
    private const MAX_QUANTITY_UNITS = 9999999999999999;

    private const REASON_DIRECTIONS = [
        'receipt' => ['in'],
        'sale' => ['out'],
        'purchase_return' => ['out'],
        'sales_return' => ['in'],
        'adjustment' => ['in', 'out'],
        'transfer' => ['in', 'out'],
    ];

    public function receive(Tenant $tenant, Product $product, Warehouse $warehouse, string|int|float $quantity, User $actor, string $reason = 'receipt', string|int|float|null $unitCost = null, ?string $reference = null, ?string $notes = null, ?WarehouseLocation $location = null): StockMovement
    {
        return $this->record($tenant, $product, $warehouse, $location, 'in', $quantity, $actor, $reason, $unitCost, $reference, $notes);
    }

    public function issue(Tenant $tenant, Product $product, Warehouse $warehouse, string|int|float $quantity, User $actor, string $reason = 'sale', ?string $reference = null, ?string $notes = null, ?WarehouseLocation $location = null): StockMovement
    {
        return $this->record($tenant, $product, $warehouse, $location, 'out', $quantity, $actor, $reason, null, $reference, $notes);
    }

    private function record(Tenant $tenant, Product $product, Warehouse $warehouse, ?WarehouseLocation $location, string $direction, string|int|float $quantity, User $actor, string $reason, string|int|float|null $unitCost, ?string $reference, ?string $notes): StockMovement
    {
        $quantityUnits = $this->toScaledUnits($quantity, 4, 999999999999, 'quantity');

        if ($quantityUnits <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero.']);
        }

        if (! in_array($direction, self::REASON_DIRECTIONS[$reason] ?? [], true)) {
            throw ValidationException::withMessages(['reason' => 'The selected movement reason is not valid for this stock direction.']);
        }

        $unitCostValue = null;

        if ($unitCost !== null) {
            $unitCostUnits = $this->toScaledUnits($unitCost, 2, 9999999999999, 'unit_cost');
            $unitCostValue = $this->formatScaledUnits($unitCostUnits, 2);
        }

        abort_unless(
            (int) $product->tenant_id === (int) $tenant->id
            && (int) $warehouse->tenant_id === (int) $tenant->id,
            404,
        );

        abort_unless($tenant->users()->whereKey($actor->id)->exists(), 403);

        return DB::transaction(function () use ($tenant, $product, $warehouse, $location, $direction, $quantityUnits, $actor, $reason, $unitCostValue, $reference, $notes): StockMovement {
            $lockedWarehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();
            $lockedProduct = Product::query()->where('tenant_id', $tenant->id)->whereKey($product->id)->lockForUpdate()->firstOrFail();

            if (! $lockedProduct->track_inventory) {
                throw ValidationException::withMessages(['product_id' => 'Inventory tracking is disabled for this product.']);
            }

            if ($lockedWarehouse->status !== 'active') {
                throw ValidationException::withMessages(['warehouse_id' => 'Stock cannot be moved into or out of an inactive warehouse.']);
            }

            if ($location === null) {
                $location = $lockedWarehouse->locations()->firstOrCreate(
                    ['code' => 'DEFAULT'],
                    ['tenant_id' => $tenant->id, 'name' => 'Default storage location', 'status' => 'active'],
                );
            }

            $location = WarehouseLocation::query()
                ->whereKey($location->id)
                ->where('tenant_id', $tenant->id)
                ->where('warehouse_id', $lockedWarehouse->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($location->status !== 'active') {
                throw ValidationException::withMessages(['location_id' => 'The selected storage location is inactive.']);
            }

            $stock = InventoryStock::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'product_id' => $lockedProduct->id,
                    'warehouse_id' => $lockedWarehouse->id,
                    'location_id' => $location->id,
                ],
                ['quantity' => '0.0000'],
            );

            $stock = InventoryStock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $beforeUnits = $this->toScaledUnits((string) $stock->quantity, 4, 999999999999, 'quantity_before');
            $afterUnits = $direction === 'in' ? $beforeUnits + $quantityUnits : $beforeUnits - $quantityUnits;

            if ($afterUnits < 0) {
                throw ValidationException::withMessages(['quantity' => 'Insufficient stock at the selected location.']);
            }

            if ($afterUnits > self::MAX_QUANTITY_UNITS) {
                throw ValidationException::withMessages(['quantity' => 'The resulting stock balance exceeds the supported quantity limit.']);
            }

            $before = $this->formatScaledUnits($beforeUnits, 4);
            $after = $this->formatScaledUnits($afterUnits, 4);
            $quantityValue = $this->formatScaledUnits($quantityUnits, 4);

            $stock->update(['quantity' => $after]);

            return StockMovement::query()->create([
                'tenant_id' => $tenant->id,
                'product_id' => $product->id,
                'warehouse_id' => $lockedWarehouse->id,
                'location_id' => $location->id,
                'created_by' => $actor->id,
                'direction' => $direction,
                'reason' => $reason,
                'quantity' => $quantityValue,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'unit_cost' => $unitCostValue,
                'reference' => $reference,
                'notes' => $notes,
            ]);
        });
    }

    private function toScaledUnits(string|int|float $value, int $decimalPlaces, int $maxWhole, string $field): int
    {
        $value = (string) $value;

        if (! preg_match('/^\\d+(?:\\.\\d{1,'.$decimalPlaces.'})?$/D', $value)) {
            throw ValidationException::withMessages([$field => 'The value must be a non-negative decimal with at most '.$decimalPlaces.' decimal places.']);
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';

        if ((int) $whole > $maxWhole) {
            throw ValidationException::withMessages([$field => 'The value exceeds the supported limit.']);
        }

        $factor = 10 ** $decimalPlaces;

        return ((int) $whole * $factor) + (int) str_pad($fraction, $decimalPlaces, '0');
    }

    private function formatScaledUnits(int $units, int $decimalPlaces): string
    {
        $factor = 10 ** $decimalPlaces;

        return intdiv($units, $factor).'.'.str_pad((string) ($units % $factor), $decimalPlaces, '0', STR_PAD_LEFT);
    }
}
