<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('warehouses', ['tenant_id', 'id'], 'unique')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->unique(['tenant_id', 'id'], 'warehouses_tenant_id_id_unique');
            });
        }
    }

    public function down(): void
    {
        // Keep the composite key: it may have existed before this migration ran.
    }
};
