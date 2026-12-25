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

        $mismatchCount = (clone $query)->count();

        if ($mismatchCount === 0) {
            $this->info('Inventory balances match the stock movement ledger.');

            return self::SUCCESS;
        }

        $this->error($mismatchCount.' inventory balance(s) do not match the movement ledger.');
        $this->table(
            ['Tenant', 'Product', 'Warehouse', 'Location', 'Balance', 'Ledger'],
            $query->limit(50)->get([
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
            ])->all(),
        );

        if ($mismatchCount > 50) {
            $this->warn('Only the first 50 mismatches are shown. No balances were modified.');
        }

        return self::FAILURE;
    }
}
