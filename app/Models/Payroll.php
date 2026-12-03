<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payroll extends Model
{
    use HasFactory;

    public const STATUS_UNPAID = 'Unpaid';
    public const STATUS_PAID = 'Paid';

    public const PAYEE_RIDER = 'rider';
    public const PAYEE_USER = 'user';
    public const PAYEE_STAFF = 'staff';

    public const PAYMENT_METHODS = [
        'Cash',
        'GCash',
        'Maya',
        'Bank Transfer',
    ];

    public const EXPENSE_CATEGORY = 'Payroll';

    protected $fillable = [
        'payroll_number',
        'payee_type',
        'rider_id',
        'user_id',
        'employee_name',
        'employee_role',
        'employee_contact',
        'wage_rate_snapshot',
        'period_start',
        'period_end',
        'period_label',
        'basic_salary',
        'additional_compensation',
        'additional_compensation_notes',
        'deductions',
        'deduction_notes',
        'gross_pay',
        'net_pay',
        'status',
        'payment_date',
        'payment_method',
        'reference_number',
        'transaction_id',
        'is_duplicate_override',
        'notes',
        'paid_at',
        'paid_by_user_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'payment_date' => 'date',
            'paid_at' => 'datetime',
            'wage_rate_snapshot' => 'decimal:2',
            'basic_salary' => 'decimal:2',
            'additional_compensation' => 'decimal:2',
            'deductions' => 'decimal:2',
            'gross_pay' => 'decimal:2',
            'net_pay' => 'decimal:2',
            'is_duplicate_override' => 'boolean',
        ];
    }

    public function rider()
    {
        return $this->belongsTo(Rider::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function paidBy()
    {
        return $this->belongsTo(User::class, 'paid_by_user_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isUnpaid(): bool
    {
        return $this->status === self::STATUS_UNPAID;
    }

    public function getFormattedPeriodAttribute(): string
    {
        if (!empty($this->period_label)) {
            return $this->period_label;
        }

        if ($this->period_start && $this->period_end) {
            if ($this->period_start->equalTo($this->period_end)) {
                return $this->period_start->format('M d, Y');
            }

            return $this->period_start->format('M d, Y') . ' – ' . $this->period_end->format('M d, Y');
        }

        return 'N/A';
    }
}
