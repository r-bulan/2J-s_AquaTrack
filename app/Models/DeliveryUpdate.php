<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DeliveryUpdate extends Model
{
    use HasFactory;

    public const EVENT_RIDER_ASSIGNED = 'rider_assigned';
    public const EVENT_ETA_SET = 'eta_set';
    public const EVENT_ETA_UPDATED = 'eta_updated';
    public const EVENT_ETA_DELAYED = 'eta_delayed';
    public const EVENT_EN_ROUTE = 'en_route';
    public const EVENT_DELIVERED = 'delivered';
    public const EVENT_FAILED = 'failed';
    public const EVENT_RESCHEDULED = 'rescheduled';
    public const EVENT_CANCELLED = 'cancelled';

    protected $fillable = [
        'delivery_id',
        'order_id',
        'customer_id',
        'event_type',
        'status',
        'title',
        'message',
        'eta_start',
        'eta_end',
        'is_delayed',
        'notes',
        'updated_by_user_id',
        'updated_by_name',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'eta_start' => 'datetime',
            'eta_end' => 'datetime',
            'is_delayed' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    public function delivery()
    {
        return $this->belongsTo(Delivery::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function getFormattedEtaAttribute(): ?string
    {
        return Delivery::formatEtaRange($this->eta_start, $this->eta_end);
    }
}
