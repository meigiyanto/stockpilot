<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('stock_adjustment_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('system_quantity', 18, 4)->nullable();
            $table->decimal('counted_quantity', 18, 4);
            $table->decimal('difference', 18, 4)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'stock_adjustment_id', 'product_id'], 'stock_adjustment_items_product_unique');
            $table->index(['tenant_id', 'product_id']);
            $table->foreign(['tenant_id', 'stock_adjustment_id'])
                ->references(['tenant_id', 'id'])
                ->on('stock_adjustments')
                ->cascadeOnDelete();
            $table->foreign(['tenant_id', 'product_id'])
                ->references(['tenant_id', 'id'])
                ->on('products')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustment_items');
    }
};
