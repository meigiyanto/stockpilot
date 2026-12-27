<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('source_warehouse_id');
            $table->unsignedBigInteger('source_location_id');
            $table->unsignedBigInteger('destination_warehouse_id');
            $table->unsignedBigInteger('destination_location_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('transfer_number', 40);
            $table->string('status', 24)->default('draft');
            $table->dateTime('posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'transfer_number']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->foreign(['tenant_id', 'source_warehouse_id'], 'st_source_warehouse_fk')
                ->references(['tenant_id', 'id'])
                ->on('warehouses')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'source_warehouse_id', 'source_location_id'], 'st_source_location_fk')
                ->references(['tenant_id', 'warehouse_id', 'id'])
                ->on('warehouse_locations')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'destination_warehouse_id'], 'st_destination_warehouse_fk')
                ->references(['tenant_id', 'id'])
                ->on('warehouses')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'destination_warehouse_id', 'destination_location_id'], 'st_destination_location_fk')
                ->references(['tenant_id', 'warehouse_id', 'id'])
                ->on('warehouse_locations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
    }
};
