<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('warehouse_id');
            $table->string('code', 32);
            $table->string('name', 120);
            $table->string('zone', 60)->nullable();
            $table->string('aisle', 60)->nullable();
            $table->string('rack', 60)->nullable();
            $table->string('bin', 60)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('active');
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'warehouse_id', 'id'], 'warehouse_locations_tenant_warehouse_id_unique');
            $table->unique(['tenant_id', 'warehouse_id', 'code'], 'warehouse_locations_code_unique');
            $table->index(['tenant_id', 'warehouse_id', 'status']);
            $table->foreign(['tenant_id', 'warehouse_id'])
                ->references(['tenant_id', 'id'])
                ->on('warehouses')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_locations');
    }
};
