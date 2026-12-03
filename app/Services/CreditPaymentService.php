<?php

namespace App\Services;

use App\Models\CreditLedger;
use App\Models\CreditPayment;
use App\Models\Customer;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreditPaymentService
{
    public function __construct(
        protected ActivityLogService $activityLogService
    ) {}

    /**
     * Record a credit debt repayment against a customer's credit ledger.
     *
     * Concurrency safe via row-level locking (lockForUpdate) on credit_ledgers.
     * Guaranteed atomic: wraps payment creation, balance update, finance transaction, and activity log.
     *
     * @param Customer $customer
     * @param array $data
     * @param User $user
     * @return CreditPayment
     * @throws ValidationException
     */
    public function recordPayment(Customer $customer, array $data, User $user): CreditPayment
    {
        return DB::transaction(function () use ($customer, $data, $user) {
            // 1. Concurrency lock on the customer's credit ledger row
            $creditLedger = CreditLedger::where('customer_id', $customer->id)
                ->lockForUpdate()
                ->first();

            if (!$creditLedger) {
                throw ValidationException::withMessages([
                    'amount' => ['This customer has no credit ledger record.'],
                ]);
            }

            // 2. Validate current outstanding balance (after acquiring row lock)
            $currentBalance = (float) $creditLedger->amount_owed;

            if ($currentBalance <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['This customer has no outstanding balance.'],
                ]);
            }

            // 3. Validate payment amount
            $amount = isset($data['amount']) ? (float) $data['amount'] : 0.0;
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment amount must be greater than zero.'],
                ]);
            }

            // Guard against overpayment using bccomp for currency precision
            if (bccomp((string) $amount, (string) $currentBalance, 2) === 1) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment cannot be greater than the outstanding balance.'],
                ]);
            }

            // 4. Validate payment method (Credit is rejected as repayment method)
            $method = trim((string) ($data['payment_method'] ?? 'Cash'));
            $validMethods = ['Cash', 'GCash', 'Maya', 'Bank Transfer'];
            $allowCustomOnline = !empty($data['allow_custom_online_method']);

            if (strcasecmp($method, 'Credit') === 0 || $method === '' || (!$allowCustomOnline && !in_array($method, $validMethods, true))) {
                throw ValidationException::withMessages([
                    'payment_method' => ['Please select a valid payment method (Cash, GCash, Maya, or Bank Transfer). Credit is not accepted for debt repayments.'],
                ]);
            }

            // 5. Backend Idempotency Guard
            if (!empty($data['idempotency_key'])) {
                $existingPayment = CreditPayment::where('idempotency_key', $data['idempotency_key'])->first();
                if ($existingPayment) {
                    return $existingPayment;
                }
            }

            // 6. Calculate new balance using bcsub to prevent floating-point inaccuracies
            $newBalance = (float) bcsub((string) $currentBalance, (string) $amount, 2);
            $newBalance = max(0, $newBalance);

            // 7. Determine new credit status
            $newStatus = ($newBalance <= 0) ? 'Settled' : 'Outstanding';

            $paymentDate = !empty($data['payment_date'])
                ? Carbon::parse($data['payment_date'])->toDateString()
                : now()->toDateString();

            // 8. Generate unique payment number
            $paymentNumber = $this->generatePaymentNumber();

            // 9. Create CreditPayment record
            $payment = CreditPayment::create([
                'payment_number' => $paymentNumber,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'credit_ledger_id' => $creditLedger->id,
                'amount' => $amount,
                'payment_date' => $paymentDate,
                'payment_method' => $method,
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'previous_balance' => $currentBalance,
                'remaining_balance' => $newBalance,
                'recorded_by' => $user->id,
                'recorded_by_name' => $user->name,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            // 10. Update CreditLedger
            $creditLedger->update([
                'amount_owed' => $newBalance,
                'last_payment_date' => $paymentDate,
                'status' => $newStatus,
            ]);

            // 11. Create Finance Transaction (Distinct from normal Water Sales revenue)
            $transaction = Transaction::create([
                'type' => 'income',
                'category' => 'Debt Collection',
                'amount' => $amount,
                'date' => $paymentDate,
                'description' => sprintf(
                    'Credit Debt Repayment - %s (Payment #%s%s)',
                    $customer->name,
                    $paymentNumber,
                    !empty($payment->notes) ? ' - ' . $payment->notes : ''
                ),
                'payment_method' => $method,
                'reference_number' => $data['reference_number'] ?? null,
            ]);

            $payment->update(['transaction_id' => $transaction->id]);

            // 12. Create Activity Log using ActivityLogService
            $this->activityLogService->log(
                action: 'Credit Payment Recorded',
                entityType: 'Customer',
                entityId: $customer->id,
                description: sprintf(
                    'Credit payment of ₱%.2f recorded for %s via %s (Payment #%s). Previous: ₱%.2f, Remaining: ₱%.2f (Status: %s)',
                    $amount,
                    $customer->name,
                    $method,
                    $paymentNumber,
                    $currentBalance,
                    $newBalance,
                    $newStatus
                ),
                oldValues: [
                    'amount_owed' => $currentBalance,
                    'status' => $creditLedger->getOriginal('status'),
                ],
                newValues: [
                    'amount_owed' => $newBalance,
                    'status' => $newStatus,
                    'payment_number' => $paymentNumber,
                    'amount' => $amount,
                    'payment_method' => $method,
                    'recorded_by' => $user->name,
                ]
            );

            return $payment;
        });
    }

    /**
     * Generate unique payment identifier.
     */
    protected function generatePaymentNumber(): string
    {
        do {
            $number = 'CPAY-' . date('Ymd') . '-' . strtoupper(Str::random(5));
        } while (CreditPayment::where('payment_number', $number)->exists());

        return $number;
    }
}
