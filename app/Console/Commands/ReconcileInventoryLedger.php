<?php

namespace App\\Console\\Commands;

use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;

class ReconcileInventoryLedger extends Command
{
    protected $signature = 'inventory:reconcile {--tenant= : Limit reconciliation to one tenant ID}';

    protected $description = 'Compare inventory balances with the immutable stock movement ledger';

    public function handle(): int
    {
        $tenantOption = $tenantOption;

        if ($tenantOption !== null && ! ctype_digit((string) $tenantOption)) {
            $this->error('The --tenant option must be a numeric tenant ID.');

            return self::FAILURE;
        }

        $ledger = DB::table('stock_movements')
            ->select(['tenant_id', 'product_id', 'warehouse_id', 'location_id'])
            ->selectRaw("SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) AS ledger_quantity")
            ->groupBy('tenant_id', 'product_id', 'warehouse_id', 'location_id');

        $query = DB::table('inventory_stocks as stocks')
            ->leftJoinSub($ledger, 'ledger', function ($join): void {
                $join->on('ledger.tenant_id', '=', 'stocks.tenant_id')
                    ->on('ledger.product_id', '=', 'stocks.product_id')
                    ->on('ledger.warehouse_id', '=', 'stocks.warehouse_id')
                    ->on('ledger.location_id', '=', 'stocks.location_id');
            })
            ->whereRaw('ROUND(stocks.quantity, 4) <> ROUND(COALESCE(ledger.ledger_quantity, 0), 4)')
            ->when($this->option('tenant'), fn ($builder, $tenantId) => $builder->where('stocks.tenant_id', $tenantId));

        $orphanQuery = DB::query()
            ->fromSub(clone $ledger, 'ledger')
            ->leftJoin('inventory_stocks as stocks', function ($join): void {
                $join->on('stocks.tenant_id', '=', 'ledger.tenant_id')
                    ->on('stocks.product_id', '=', 'ledger.product_id')
                    ->on('stocks.warehouse_id', '=', 'ledger.warehouse_id')
                    ->on('stocks.location_id', '=', 'ledger.location_id');
            })
            ->whereNull('stocks.id')
            ->when($this->option('tenant'), fn ($builder, $tenantId) => $builder->where('ledger.tenant_id', $tenantId));

        [$balanceMismatchCount, $orphanCount, $balanceRows, $orphanRows] = DB::transaction(function () use ($query, $orphanQuery): array {
            $balanceMismatchCount = (clone $query)->count();
            $orphanCount = (clone $orphanQuery)->count();

            $balanceRows = $query->limit(50)->get([
                'stocks.tenant_id',
                'stocks.product_id',
                'stocks.warehouse_id',
                'stocks.location_id',
                'stocks.quantity',
                DB::raw('COALESCE(ledger.ledger_quantity, 0) AS ledger_quantity'),
            ])->map(fn ($row): array => [
                $row->tenant_id,
                $row->product_id,
                $row->warehouse_id,
                $row->location_id,
                $row->quantity,
                $row->ledger_quantity,
            ])->all();

            $orphanRows = $orphanQuery->limit(50)->get([
                'ledger.tenant_id',
                'ledger.product_id',
                'ledger.warehouse_id',
                'ledger.location_id',
                'ledger.ledger_quantity',
            ])->map(fn ($row): array => [
                $row->tenant_id,
                $row->product_id,
                $row->warehouse_id,
                $row->location_id,
                $row->ledger_quantity,
            ])->all();

            return [$balanceMismatchCount, $orphanCount, $balanceRows, $orphanRows];
        });

        $mismatchCount = $balanceMismatchCount + $orphanCount;

        if ($mismatchCount === 0) {
            $this->info('Inventory balances match the stock movement ledger.');

            return self::SUCCESS;
        }

        $this->error($mismatchCount.' inventory ledger discrepancy(ies) found: '.$balanceMismatchCount.' balance mismatches and '.$orphanCount.' movement groups without a balance row.');
        $this->table(
            ['Tenant', 'Product', 'Warehouse', 'Location', 'Balance', 'Ledger'],
            $balanceRows,
        );

        if ($balanceMismatchCount > 50) {
            $this->warn('Only the first 50 balance mismatches are shown.');
        }

        if ($orphanCount > 0) {
            $this->table(
                ['Tenant', 'Product', 'Warehouse', 'Location', 'Ledger'],
                $orphanRows,
            );
        }

        $this->warn('No balances were modified. Investigate and reconcile discrepancies with an approved corrective movement.');

        return self::FAILURE;
    }
}
