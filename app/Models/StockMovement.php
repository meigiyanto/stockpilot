<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new \\LogicException('Stock movements are append-only. Record a compensating event instead.'));
        static::deleting(fn () => throw new \\LogicException('Stock movements cannot be deleted through the application.'));
    }

    protected $fillable = [
        'tenant_id', 'product_id', 'warehouse_id', 'location_id', 'created_by', 'direction',
        'reason', 'quantity', 'quantity_before', 'quantity_after', 'unit_cost', 'reference', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'quantity_before' => 'decimal:4',
            'quantity_after' => 'decimal:4',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
