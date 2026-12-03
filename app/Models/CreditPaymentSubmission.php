<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CreditPaymentSubmission extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'Pending';
    public const STATUS_APPROVED = 'Approved';
    public const STATUS_REJECTED = 'Rejected';

    public const ONLINE_METHODS = ['GCash', 'Maya', 'Bank Transfer'];

    protected $fillable = [
        'submission_number',
        'customer_id',
        'customer_name',
        'credit_ledger_id',
        'payment_qr_code_id',
        'credit_payment_id',
        'amount',
        'payment_method',
        'reference_number',
        'proof_path',
        'proof_original_name',
        'proof_mime_type',
        'proof_size',
        'customer_notes',
        'status',
        'reviewed_by',
        'reviewed_by_name',
        'reviewed_at',
        'rejection_remarks',
        'owner_notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'proof_size' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isProofPdf(): bool
    {
        return strcasecmp((string) $this->proof_mime_type, 'application/pdf') === 0
            || str_ends_with(strtolower((string) $this->proof_path), '.pdf');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function creditLedger()
    {
        return $this->belongsTo(CreditLedger::class);
    }

    public function paymentQrCode()
    {
        return $this->belongsTo(PaymentQrCode::class);
    }

    public function creditPayment()
    {
        return $this->belongsTo(CreditPayment::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
