<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('warehouse_locations', ['tenant_id', 'warehouse_id', 'id'], 'unique')) {
            Schema::table('warehouse_locations', function (Blueprint $table) {
                $table->unique(
                    ['tenant_id', 'warehouse_id', 'id'],
                    'warehouse_locations_tenant_warehouse_id_unique'
                );
            });
        }

        if (! Schema::hasColumn('inventory_stocks', 'location_id')) {
            Schema::table('inventory_stocks', function (Blueprint $table) {
                $table->unsignedBigInteger('location_id')->nullable()->after('warehouse_id');
            });
        }

        if (! Schema::hasColumn('stock_movements', 'location_id')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->unsignedBigInteger('location_id')->nullable()->after('warehouse_id');
            });
        }

        DB::table('warehouses')
            ->select(['id', 'tenant_id'])
            ->orderBy('id')
            ->chunkById(100, function ($warehouses): void {
                foreach ($warehouses as $warehouse) {
                    $locationId = DB::table('warehouse_locations')
                        ->where('tenant_id', $warehouse->tenant_id)
                        ->where('warehouse_id', $warehouse->id)
                        ->where('code', 'DEFAULT')
                        ->value('id');

                    if (! $locationId) {
                        $locationId = DB::table('warehouse_locations')->insertGetId([
                            'tenant_id' => $warehouse->tenant_id,
                            'warehouse_id' => $warehouse->id,
                            'code' => 'DEFAULT',
                            'name' => 'Default storage location',
                            'status' => 'active',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    DB::table('inventory_stocks')
                        ->where('tenant_id', $warehouse->tenant_id)
                        ->where('warehouse_id', $warehouse->id)
                        ->whereNull('location_id')
                        ->update(['location_id' => $locationId]);

                    DB::table('stock_movements')
                        ->where('tenant_id', $warehouse->tenant_id)
                        ->where('warehouse_id', $warehouse->id)
                        ->whereNull('location_id')
                        ->update(['location_id' => $locationId]);
                }
            });

        Schema::table('inventory_stocks', function (Blueprint $table) {
            $table->unsignedBigInteger('location_id')->nullable(false)->change();
        });

        if (! Schema::hasIndex('inventory_stocks', ['tenant_id', 'product_id'], 'index')) {
            Schema::table('inventory_stocks', function (Blueprint $table) {
                $table->index(['tenant_id', 'product_id'], 'inventory_stocks_tenant_product_index');
            });
        }

        if (Schema::hasIndex('inventory_stocks', ['tenant_id', 'product_id', 'warehouse_id'], 'unique')) {
            Schema::table('inventory_stocks', function (Blueprint $table) {
                $table->dropUnique('inventory_stocks_product_warehouse_unique');
            });
        }

        if (! Schema::hasIndex('inventory_stocks', ['tenant_id', 'product_id', 'warehouse_id', 'location_id'], 'unique')) {
            Schema::table('inventory_stocks', function (Blueprint $table) {
                $table->unique(
                    ['tenant_id', 'product_id', 'warehouse_id', 'location_id'],
                    'inventory_stocks_product_warehouse_location_unique'
                );
            });
        }

        if (! Schema::hasIndex('inventory_stocks', ['tenant_id', 'warehouse_id', 'location_id'], 'index')) {
            Schema::table('inventory_stocks', function (Blueprint $table) {
                $table->index(
                    ['tenant_id', 'warehouse_id', 'location_id'],
                    'inventory_stocks_location_reference_index'
                );
            });
        }

        Schema::table('inventory_stocks', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'warehouse_id', 'location_id'])
                ->references(['tenant_id', 'warehouse_id', 'id'])
                ->on('warehouse_locations')
                ->restrictOnDelete();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('location_id')->nullable(false)->change();
        });

        if (! Schema::hasIndex('stock_movements', ['tenant_id', 'product_id', 'warehouse_id', 'location_id', 'created_at'], 'index')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->index(
                    ['tenant_id', 'product_id', 'warehouse_id', 'location_id', 'created_at'],
                    'stock_movements_location_history_index'
                );
            });
        }

        if (! Schema::hasIndex('stock_movements', ['tenant_id', 'warehouse_id', 'location_id'], 'index')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->index(
                    ['tenant_id', 'warehouse_id', 'location_id'],
                    'stock_movements_location_reference_index'
                );
            });
        }

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'warehouse_id', 'location_id'])
                ->references(['tenant_id', 'warehouse_id', 'id'])
                ->on('warehouse_locations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'warehouse_id', 'location_id']);
            $table->dropIndex('stock_movements_location_history_index');
            $table->dropIndex('stock_movements_location_reference_index');
            $table->dropColumn('location_id');
        });

        Schema::table('inventory_stocks', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'warehouse_id', 'location_id']);
            $table->dropUnique('inventory_stocks_product_warehouse_location_unique');
            $table->dropIndex('inventory_stocks_location_reference_index');
            $table->dropIndex('inventory_stocks_tenant_product_index');
            $table->dropColumn('location_id');
            $table->unique(
                ['tenant_id', 'product_id', 'warehouse_id'],
                'inventory_stocks_product_warehouse_unique'
            );
        });

        Schema::table('warehouse_locations', function (Blueprint $table) {
            $table->dropUnique('warehouse_locations_tenant_warehouse_id_unique');
        });
    }
};
