<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JugInventoryMovement extends Model
{
    use HasFactory;

    public const TYPE_ADD_STOCK = 'add_stock';
    public const TYPE_REMOVE_STOCK = 'remove_stock';
    public const TYPE_MARKED_DAMAGED = 'marked_damaged';
    public const TYPE_RESTORE_DAMAGED = 'restore_damaged';
    public const TYPE_DISPOSE_DAMAGED = 'dispose_damaged';
    public const TYPE_MARKED_MISSING = 'marked_missing';
    public const TYPE_RECOVER_MISSING = 'recover_missing';
    public const TYPE_MANUAL_RECONCILIATION = 'manual_reconciliation';
    public const TYPE_DELIVERY_ASSIGNED = 'delivery_assigned';
    public const TYPE_DELIVERY_COMPLETED = 'delivery_completed';
    public const TYPE_DELIVERY_FAILED = 'delivery_failed';
    public const TYPE_ORDER_CANCELLED = 'order_cancelled';
    public const TYPE_CUSTOMER_ADJUSTMENT = 'customer_adjustment';

    public const TYPE_LABELS = [
        self::TYPE_ADD_STOCK => 'Added / Purchased Jugs',
        self::TYPE_REMOVE_STOCK => 'Retired / Removed Jugs',
        self::TYPE_MARKED_DAMAGED => 'Marked Damaged',
        self::TYPE_RESTORE_DAMAGED => 'Repaired / Restored Jugs',
        self::TYPE_DISPOSE_DAMAGED => 'Disposed Damaged Jugs',
        self::TYPE_MARKED_MISSING => 'Marked Missing / Lost',
        self::TYPE_RECOVER_MISSING => 'Recovered Missing Jugs',
        self::TYPE_MANUAL_RECONCILIATION => 'Physical Reconciliation',
        self::TYPE_DELIVERY_ASSIGNED => 'Assigned to Rider',
        self::TYPE_DELIVERY_COMPLETED => 'Delivered / Returned Jugs',
        self::TYPE_DELIVERY_FAILED => 'Failed Delivery — Returned',
        self::TYPE_ORDER_CANCELLED => 'Order Cancelled — Returned',
        self::TYPE_CUSTOMER_ADJUSTMENT => 'Customer Balance Adjusted',
    ];

    protected $fillable = [
        'jug_inventory_id',
        'movement_type',
        'target_bucket',
        'previous_quantity',
        'quantity_change',
        'new_quantity',
        'previous_available',
        'new_available',
        'reason',
        'movement_date',
        'customer_id',
        'customer_name',
        'order_id',
        'delivery_id',
        'recorded_by',
        'recorded_by_name',
    ];

    protected function casts(): array
    {
        return [
            'previous_quantity' => 'integer',
            'quantity_change' => 'integer',
            'new_quantity' => 'integer',
            'previous_available' => 'integer',
            'new_available' => 'integer',
            'movement_date' => 'date',
        ];
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->movement_type] ?? ucwords(str_replace('_', ' ', $this->movement_type));
    }

    public function jugInventory()
    {
        return $this->belongsTo(JugInventory::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function delivery()
    {
        return $this->belongsTo(Delivery::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
