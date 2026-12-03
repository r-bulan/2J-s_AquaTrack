<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CreditPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'payment_number',
        'customer_id',
        'customer_name',
        'credit_ledger_id',
        'transaction_id',
        'amount',
        'payment_date',
        'payment_method',
        'reference_number',
        'notes',
        'previous_balance',
        'remaining_balance',
        'recorded_by',
        'recorded_by_name',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date',
            'previous_balance' => 'decimal:2',
            'remaining_balance' => 'decimal:2',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function creditLedger()
    {
        return $this->belongsTo(CreditLedger::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function submission()
    {
        return $this->hasOne(CreditPaymentSubmission::class);
    }
}
