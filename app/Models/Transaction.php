<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'category',
        'amount',
        'date',
        'description',
        'order_id',
        'payment_method',
        'reference_number',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'date' => 'date',
        ];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function creditPayment()
    {
        return $this->hasOne(CreditPayment::class);
    }

    public function payroll()
    {
        return $this->hasOne(Payroll::class);
    }
}
