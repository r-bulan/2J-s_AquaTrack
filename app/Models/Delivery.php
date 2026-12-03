<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    use HasFactory;

    public const FAILURE_REASONS = [
        'Customer unavailable',
        'Wrong/incomplete address',
        'Customer refused delivery',
        'No safe access',
        'Vehicle/transport problem',
        'Water/product issue',
        'Other',
    ];

    public const RESOLUTION_PENDING_REVIEW = 'pending_review';
    public const RESOLUTION_RESCHEDULED = 'rescheduled';
    public const RESOLUTION_CANCELLED = 'cancelled';
    public const RESOLUTION_RESOLVED = 'resolved';

    protected $fillable = [
        'order_id',
        'customer_name',
        'customer_phone',
        'address',
        'area',
        'rider_id',
        'rider_name',
        'route_order',
        'status',
        'failure_reason',
        'failure_notes',
        'failed_at',
        'failed_by_user_id',
        'retry_count',
        'failure_resolution',
        'resolved_at',
        'resolved_by_user_id',
        'delivery_date',
        'eta_start',
        'eta_end',
        'eta_notes',
        'is_delayed',
        'eta_updated_at',
        'eta_updated_by_user_id',
        'proof_photo',
        'signature',
        'notes',
        'jug_count',
        'round_count',
        'flat_count',
        'returned_jugs',
        'gallon_type',
    ];

    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'eta_start' => 'datetime',
            'eta_end' => 'datetime',
            'is_delayed' => 'boolean',
            'eta_updated_at' => 'datetime',
            'failed_at' => 'datetime',
            'resolved_at' => 'datetime',
            'route_order' => 'integer',
            'retry_count' => 'integer',
            'jug_count' => 'integer',
            'round_count' => 'integer',
            'flat_count' => 'integer',
            'returned_jugs' => 'integer',
        ];
    }

    public function getBreakdownAttribute(): string
    {
        if ($this->round_count > 0 && $this->flat_count > 0) {
            return "{$this->round_count} Round + {$this->flat_count} Flat ({$this->jug_count} Jugs)";
        }
        if ($this->round_count > 0) {
            return "{$this->round_count}x Round Gallon" . ($this->round_count > 1 ? 's' : '');
        }
        if ($this->flat_count > 0) {
            return "{$this->flat_count}x Flat Gallon" . ($this->flat_count > 1 ? 's' : '');
        }
        return "{$this->jug_count}x {$this->gallon_type} Gallon" . ($this->jug_count > 1 ? 's' : '');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function rider()
    {
        return $this->belongsTo(Rider::class);
    }

    public function attempts()
    {
        return $this->hasMany(DeliveryAttempt::class)->orderBy('attempt_number', 'asc');
    }

    public function latestAttempt()
    {
        return $this->hasOne(DeliveryAttempt::class)->latestOfMany('attempt_number');
    }

    public function failedByUser()
    {
        return $this->belongsTo(User::class, 'failed_by_user_id');
    }

    public function resolvedByUser()
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function etaUpdatedBy()
    {
        return $this->belongsTo(User::class, 'eta_updated_by_user_id');
    }

    public function updates()
    {
        return $this->hasMany(DeliveryUpdate::class)->orderBy('created_at', 'desc')->orderBy('id', 'desc');
    }

    public function latestUpdate()
    {
        return $this->hasOne(DeliveryUpdate::class)->latestOfMany('id');
    }

    public static function formatEtaRange(?CarbonInterface $start, ?CarbonInterface $end): ?string
    {
        if (!$start) {
            return null;
        }

        if (!$end || $start->equalTo($end)) {
            return $start->format('M d, Y, g:i A');
        }

        if ($start->isSameDay($end)) {
            return $start->format('M d, Y, g:i A') . ' – ' . $end->format('g:i A');
        }

        return $start->format('M d, Y, g:i A') . ' – ' . $end->format('M d, Y, g:i A');
    }

    public function getFormattedEtaAttribute(): ?string
    {
        return static::formatEtaRange($this->eta_start, $this->eta_end);
    }

    public function getHasEtaAttribute(): bool
    {
        return $this->eta_start !== null;
    }

    public function getCustomerStatusMessageAttribute(): string
    {
        return match ($this->status) {
            'Delivered' => 'Your water delivery has been completed.',
            'Failed' => $this->failure_resolution === self::RESOLUTION_CANCELLED
                ? 'This delivery could not be completed and the order was cancelled.'
                : 'Delivery was unsuccessful (' . ($this->failure_reason ?: 'delivery issue') . '). Our team will review and coordinate a rescheduled delivery.',
            'En Route' => $this->is_delayed
                ? 'Your delivery is currently delayed. Our rider is on the way and will arrive as soon as possible.'
                : 'Rider ' . ($this->rider_name ?: 'assigned') . ' is on the way with your water delivery.',
            default => $this->is_delayed
                ? 'Your scheduled delivery is experiencing a delay. Thank you for your patience.'
                : 'Your order is confirmed and assigned to Rider ' . ($this->rider_name ?: 'our delivery team') . '.',
        };
    }
}
