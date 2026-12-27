<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('location_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('adjustment_number', 40);
            $table->string('status', 24)->default('draft');
            $table->dateTime('posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'adjustment_number']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->foreign(['tenant_id', 'warehouse_id'], 'sa_warehouse_fk')
                ->references(['tenant_id', 'id'])
                ->on('warehouses')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'warehouse_id', 'location_id'], 'sa_location_fk')
                ->references(['tenant_id', 'warehouse_id', 'id'])
                ->on('warehouse_locations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
