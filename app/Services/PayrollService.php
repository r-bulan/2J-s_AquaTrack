<?php

namespace App\Services;

use App\Models\Payroll;
use App\Models\Rider;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PayrollService
{
    public function __construct(
        protected ActivityLogService $activityLogService
    ) {}

    /**
     * Compute gross and net pay accurately with BCMath (scale 2).
     *
     * @return array{basic_salary: string, additional_compensation: string, deductions: string, gross_pay: string, net_pay: string}
     */
    public function computeTotals(float|string $basic, float|string|null $additional = 0, float|string|null $deductions = 0): array
    {
        $basicFloat = (float) $basic;
        $additionalFloat = (float) ($additional ?? 0);
        $deductionsFloat = (float) ($deductions ?? 0);

        if ($basicFloat < 0 || $additionalFloat < 0 || $deductionsFloat < 0) {
            throw new \InvalidArgumentException('Salary, additional compensation, and deductions must be non-negative.');
        }

        $basicStr = number_format($basicFloat, 2, '.', '');
        $additionalStr = number_format($additionalFloat, 2, '.', '');
        $deductionsStr = number_format($deductionsFloat, 2, '.', '');

        $grossStr = bcadd($basicStr, $additionalStr, 2);
        $netStr = bcsub($grossStr, $deductionsStr, 2);

        if (bccomp($deductionsStr, $grossStr, 2) > 0) {
            throw new \InvalidArgumentException('Deductions cannot exceed gross pay.');
        }

        if (bccomp($netStr, '0.00', 2) <= 0) {
            throw new \InvalidArgumentException('Net pay must be greater than zero.');
        }

        return [
            'basic_salary' => $basicStr,
            'additional_compensation' => $additionalStr,
            'deductions' => $deductionsStr,
            'gross_pay' => $grossStr,
            'net_pay' => $netStr,
        ];
    }

    /**
     * Check for overlapping/duplicate payroll records for the same employee and period.
     */
    public function findConflictingPayroll(
        string $payeeType,
        ?int $riderId,
        ?int $userId,
        string $employeeName,
        string $periodStart,
        string $periodEnd,
        ?int $ignorePayrollId = null
    ): ?Payroll {
        $start = Carbon::parse($periodStart)->toDateString();
        $end = Carbon::parse($periodEnd)->toDateString();

        $query = Payroll::query()
            ->whereDate('period_start', '<=', $end)
            ->whereDate('period_end', '>=', $start);

        if ($ignorePayrollId !== null) {
            $query->where('id', '!=', $ignorePayrollId);
        }

        if ($payeeType === Payroll::PAYEE_RIDER && $riderId !== null) {
            $query->where('payee_type', Payroll::PAYEE_RIDER)->where('rider_id', $riderId);
        } elseif ($payeeType === Payroll::PAYEE_USER && $userId !== null) {
            $query->where('payee_type', Payroll::PAYEE_USER)->where('user_id', $userId);
        } else {
            $normalizedName = mb_strtolower(trim($employeeName));
            $query->where('payee_type', Payroll::PAYEE_STAFF)
                ->whereRaw('LOWER(employee_name) = ?', [$normalizedName]);
        }

        return $query->first();
    }

    public function generatePayrollNumber(): string
    {
        $prefix = 'PAY-' . now()->format('Ymd') . '-';
        $latest = Payroll::where('payroll_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->first();

        $nextSeq = 1;
        if ($latest) {
            $parts = explode('-', $latest->payroll_number);
            $lastSeq = (int) end($parts);
            $nextSeq = $lastSeq + 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Capture immutable employee snapshot fields so payroll history persists if rider/user info changes.
     */
    public function resolveEmployeeSnapshot(array $data): array
    {
        $payeeType = $data['payee_type'];

        if ($payeeType === Payroll::PAYEE_RIDER) {
            $rider = Rider::with('user')->findOrFail($data['rider_id']);

            return [
                'payee_type' => Payroll::PAYEE_RIDER,
                'rider_id' => $rider->id,
                'user_id' => $rider->user_id,
                'employee_name' => $rider->name,
                'employee_role' => 'Delivery Rider',
                'employee_contact' => $rider->phone,
                'wage_rate_snapshot' => $rider->wage_rate,
            ];
        }

        if ($payeeType === Payroll::PAYEE_USER) {
            $user = User::with('rider')->findOrFail($data['user_id']);
            if ($user->isCustomer()) {
                throw new \InvalidArgumentException('Customers cannot be assigned payroll records.');
            }

            return [
                'payee_type' => Payroll::PAYEE_USER,
                'rider_id' => $user->rider?->id,
                'user_id' => $user->id,
                'employee_name' => $user->name,
                'employee_role' => $user->isAdmin() ? 'Admin / Station Staff' : ucfirst($user->role) . ' Staff',
                'employee_contact' => $user->email,
                'wage_rate_snapshot' => $user->rider?->wage_rate,
            ];
        }

        $name = trim((string) ($data['employee_name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Employee name is required for station staff payroll.');
        }

        return [
            'payee_type' => Payroll::PAYEE_STAFF,
            'rider_id' => null,
            'user_id' => null,
            'employee_name' => $name,
            'employee_role' => trim((string) ($data['employee_role'] ?? '')) ?: 'Station Employee',
            'employee_contact' => trim((string) ($data['employee_contact'] ?? '')) ?: null,
            'wage_rate_snapshot' => null,
        ];
    }

    /**
     * Create a new payroll record (Unpaid or immediately Paid with 1-to-1 expense creation).
     */
    public function create(array $data, ?User $actor = null): Payroll
    {
        return DB::transaction(function () use ($data, $actor) {
            $actorId = $actor?->id ?? Auth::id();
            $snapshot = $this->resolveEmployeeSnapshot($data);
            $totals = $this->computeTotals(
                $data['basic_salary'],
                $data['additional_compensation'] ?? 0,
                $data['deductions'] ?? 0
            );

            $periodStart = Carbon::parse($data['period_start'])->toDateString();
            $periodEnd = Carbon::parse($data['period_end'])->toDateString();
            if ($periodEnd < $periodStart) {
                throw new \InvalidArgumentException('Salary period end date must be on or after start date.');
            }

            $allowDuplicate = !empty($data['allow_duplicate']);
            $conflict = $this->findConflictingPayroll(
                $snapshot['payee_type'],
                $snapshot['rider_id'],
                $snapshot['user_id'],
                $snapshot['employee_name'],
                $periodStart,
                $periodEnd
            );

            if ($conflict && !$allowDuplicate) {
                throw new \DomainException(
                    "A payroll record ({$conflict->payroll_number}) already exists for {$snapshot['employee_name']} covering {$conflict->formatted_period}. Check 'Allow duplicate payroll' only if this is an intentional additional payout."
                );
            }

            $payroll = Payroll::create([
                'payroll_number' => $this->generatePayrollNumber(),
                'payee_type' => $snapshot['payee_type'],
                'rider_id' => $snapshot['rider_id'],
                'user_id' => $snapshot['user_id'],
                'employee_name' => $snapshot['employee_name'],
                'employee_role' => $snapshot['employee_role'],
                'employee_contact' => $snapshot['employee_contact'],
                'wage_rate_snapshot' => $snapshot['wage_rate_snapshot'],
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'period_label' => !empty(trim((string) ($data['period_label'] ?? ''))) ? trim((string) $data['period_label']) : null,
                'basic_salary' => $totals['basic_salary'],
                'additional_compensation' => $totals['additional_compensation'],
                'additional_compensation_notes' => $this->nullIfEmpty($data['additional_compensation_notes'] ?? null),
                'deductions' => $totals['deductions'],
                'deduction_notes' => $this->nullIfEmpty($data['deduction_notes'] ?? null),
                'gross_pay' => $totals['gross_pay'],
                'net_pay' => $totals['net_pay'],
                'status' => Payroll::STATUS_UNPAID,
                'payment_date' => null,
                'payment_method' => null,
                'reference_number' => $this->nullIfEmpty($data['reference_number'] ?? null),
                'transaction_id' => null,
                'is_duplicate_override' => $conflict !== null && $allowDuplicate,
                'notes' => $this->nullIfEmpty($data['notes'] ?? null),
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);

            if (($data['status'] ?? Payroll::STATUS_UNPAID) === Payroll::STATUS_PAID) {
                $payroll = $this->applyPaidExpense(
                    $payroll,
                    $data['payment_date'] ?? now()->toDateString(),
                    $data['payment_method'] ?? 'Cash',
                    $this->nullIfEmpty($data['reference_number'] ?? null),
                    $this->nullIfEmpty($data['notes'] ?? null),
                    $actorId
                );
            }

            $this->activityLogService->log(
                action: 'Payroll Created',
                entityType: 'Payroll',
                entityId: $payroll->id,
                description: sprintf(
                    'Created %s payroll %s for %s (%s) — Net Pay: ₱%s',
                    $payroll->status,
                    $payroll->payroll_number,
                    $payroll->employee_name,
                    $payroll->formatted_period,
                    number_format((float) $payroll->net_pay, 2)
                ),
                newValues: $payroll->toArray()
            );

            return $payroll->fresh(['rider', 'user', 'transaction', 'paidBy']);
        });
    }

    /**
     * Update an existing payroll record while preserving employee snapshot and preventing duplicate expenses.
     */
    public function update(Payroll $payroll, array $data, ?User $actor = null): Payroll
    {
        return DB::transaction(function () use ($payroll, $data, $actor) {
            $locked = Payroll::lockForUpdate()->with('transaction')->findOrFail($payroll->id);
            $oldValues = $locked->toArray();
            $actorId = $actor?->id ?? Auth::id();

            $totals = $this->computeTotals(
                $data['basic_salary'],
                $data['additional_compensation'] ?? 0,
                $data['deductions'] ?? 0
            );

            $periodStart = Carbon::parse($data['period_start'])->toDateString();
            $periodEnd = Carbon::parse($data['period_end'])->toDateString();
            if ($periodEnd < $periodStart) {
                throw new \InvalidArgumentException('Salary period end date must be on or after start date.');
            }

            $allowDuplicate = !empty($data['allow_duplicate']) || $locked->is_duplicate_override;
            $conflict = $this->findConflictingPayroll(
                $locked->payee_type,
                $locked->rider_id,
                $locked->user_id,
                $locked->employee_name,
                $periodStart,
                $periodEnd,
                ignorePayrollId: $locked->id
            );

            if ($conflict && !$allowDuplicate) {
                throw new \DomainException(
                    "Another payroll record ({$conflict->payroll_number}) already covers {$conflict->formatted_period} for {$locked->employee_name}."
                );
            }

            $updatePayload = [
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'period_label' => $this->nullIfEmpty($data['period_label'] ?? null),
                'basic_salary' => $totals['basic_salary'],
                'additional_compensation' => $totals['additional_compensation'],
                'additional_compensation_notes' => $this->nullIfEmpty($data['additional_compensation_notes'] ?? null),
                'deductions' => $totals['deductions'],
                'deduction_notes' => $this->nullIfEmpty($data['deduction_notes'] ?? null),
                'gross_pay' => $totals['gross_pay'],
                'net_pay' => $totals['net_pay'],
                'reference_number' => $this->nullIfEmpty($data['reference_number'] ?? null),
                'notes' => $this->nullIfEmpty($data['notes'] ?? null),
                'is_duplicate_override' => $conflict !== null && $allowDuplicate,
                'updated_by' => $actorId,
            ];

            if ($locked->isPaid()) {
                $paymentDate = Carbon::parse($data['payment_date'] ?? $locked->payment_date ?? now()->toDateString())->toDateString();
                $paymentMethod = $data['payment_method'] ?? $locked->payment_method ?? 'Cash';
                if (!in_array($paymentMethod, Payroll::PAYMENT_METHODS, true)) {
                    throw new \InvalidArgumentException("Invalid payment method '{$paymentMethod}' for paid payroll.");
                }

                $updatePayload['payment_date'] = $paymentDate;
                $updatePayload['payment_method'] = $paymentMethod;
                $locked->update($updatePayload);

                // Synchronize the SINGLE linked financial expense without creating duplicates
                $description = $this->buildExpenseDescription($locked);
                $refNumber = $locked->reference_number ?: $locked->payroll_number;

                if ($locked->transaction_id && $locked->transaction) {
                    $locked->transaction->update([
                        'amount' => $locked->net_pay,
                        'date' => $paymentDate,
                        'payment_method' => $paymentMethod,
                        'reference_number' => $refNumber,
                        'description' => $description,
                    ]);
                } else {
                    $transaction = Transaction::create([
                        'type' => 'expense',
                        'category' => Payroll::EXPENSE_CATEGORY,
                        'amount' => $locked->net_pay,
                        'date' => $paymentDate,
                        'description' => $description,
                        'payment_method' => $paymentMethod,
                        'reference_number' => $refNumber,
                    ]);
                    $locked->update(['transaction_id' => $transaction->id]);
                }
            } else {
                // Unpaid payroll MUST NOT have a linked expense transaction
                $updatePayload['payment_date'] = null;
                $updatePayload['payment_method'] = null;
                $updatePayload['transaction_id'] = null;
                $locked->update($updatePayload);
            }

            $this->activityLogService->log(
                action: 'Payroll Updated',
                entityType: 'Payroll',
                entityId: $locked->id,
                description: sprintf(
                    'Updated payroll %s for %s — Net Pay: ₱%s (%s)',
                    $locked->payroll_number,
                    $locked->employee_name,
                    number_format((float) $locked->net_pay, 2),
                    $locked->status
                ),
                oldValues: $oldValues,
                newValues: $locked->fresh()->toArray()
            );

            return $locked->fresh(['rider', 'user', 'transaction', 'paidBy']);
        });
    }

    /**
     * Mark an unpaid payroll as Paid and create its single linked financial expense.
     */
    public function markAsPaid(Payroll $payroll, array $data, ?User $actor = null): Payroll
    {
        return DB::transaction(function () use ($payroll, $data, $actor) {
            $locked = Payroll::lockForUpdate()->with('transaction')->findOrFail($payroll->id);

            if ($locked->isPaid()) {
                throw new \DomainException("Payroll {$locked->payroll_number} is already marked as Paid.");
            }

            $actorId = $actor?->id ?? Auth::id();

            $locked = $this->applyPaidExpense(
                $locked,
                $data['payment_date'],
                $data['payment_method'],
                $this->nullIfEmpty($data['reference_number'] ?? $locked->reference_number),
                array_key_exists('notes', $data) ? $this->nullIfEmpty($data['notes']) : $locked->notes,
                $actorId
            );

            $this->activityLogService->log(
                action: 'Payroll Paid',
                entityType: 'Payroll',
                entityId: $locked->id,
                description: sprintf(
                    'Marked payroll %s for %s as Paid (₱%s via %s on %s, Expense TXN #%d)',
                    $locked->payroll_number,
                    $locked->employee_name,
                    number_format((float) $locked->net_pay, 2),
                    $locked->payment_method,
                    $locked->payment_date->format('Y-m-d'),
                    $locked->transaction_id
                )
            );

            return $locked->fresh(['rider', 'user', 'transaction', 'paidBy']);
        });
    }

    /**
     * Reopen a Paid payroll back to Unpaid and remove its linked expense so it is not counted as cash outflow.
     */
    public function reopen(Payroll $payroll, ?string $reason = null, ?User $actor = null): Payroll
    {
        return DB::transaction(function () use ($payroll, $reason, $actor) {
            $locked = Payroll::lockForUpdate()->with('transaction')->findOrFail($payroll->id);

            if ($locked->isUnpaid()) {
                throw new \DomainException("Payroll {$locked->payroll_number} is already Unpaid.");
            }

            $actorId = $actor?->id ?? Auth::id();
            $linkedTransaction = $locked->transaction;
            $removedTxId = $linkedTransaction?->id;

            $notes = $locked->notes;
            if ($reason !== null && trim($reason) !== '') {
                $cleanReason = trim($reason);
                $notes = $notes ? "{$notes} | Reopened: {$cleanReason}" : "Reopened: {$cleanReason}";
            }

            $locked->update([
                'status' => Payroll::STATUS_UNPAID,
                'transaction_id' => null,
                'payment_date' => null,
                'payment_method' => null,
                'paid_at' => null,
                'paid_by_user_id' => null,
                'notes' => $notes,
                'updated_by' => $actorId,
            ]);

            if ($linkedTransaction) {
                $linkedTransaction->delete();
            }

            $this->activityLogService->log(
                action: 'Payroll Reopened',
                entityType: 'Payroll',
                entityId: $locked->id,
                description: sprintf(
                    'Reopened payroll %s for %s back to Unpaid%s',
                    $locked->payroll_number,
                    $locked->employee_name,
                    $removedTxId ? " (reversed linked Expense TXN #{$removedTxId})" : ''
                )
            );

            return $locked->fresh(['rider', 'user', 'transaction', 'paidBy']);
        });
    }

    protected function applyPaidExpense(
        Payroll $payroll,
        string $paymentDate,
        string $paymentMethod,
        ?string $referenceNumber,
        ?string $notes,
        ?int $actorId
    ): Payroll {
        if (!in_array($paymentMethod, Payroll::PAYMENT_METHODS, true)) {
            throw new \InvalidArgumentException("Invalid payroll payment method '{$paymentMethod}'.");
        }

        if ((float) $payroll->net_pay <= 0) {
            throw new \DomainException('Cannot mark payroll as Paid when net pay is zero or negative.');
        }

        $parsedPaymentDate = Carbon::parse($paymentDate)->toDateString();
        $ref = $referenceNumber ?: $payroll->payroll_number;

        $payroll->fill([
            'status' => Payroll::STATUS_PAID,
            'payment_date' => $parsedPaymentDate,
            'payment_method' => $paymentMethod,
            'reference_number' => $referenceNumber,
            'notes' => $notes,
            'paid_at' => now(),
            'paid_by_user_id' => $actorId,
            'updated_by' => $actorId,
        ]);

        $description = $this->buildExpenseDescription($payroll);

        if ($payroll->transaction_id && ($existingTx = Transaction::find($payroll->transaction_id))) {
            $existingTx->update([
                'type' => 'expense',
                'category' => Payroll::EXPENSE_CATEGORY,
                'amount' => $payroll->net_pay,
                'date' => $parsedPaymentDate,
                'description' => $description,
                'payment_method' => $paymentMethod,
                'reference_number' => $ref,
            ]);
            $payroll->save();
        } else {
            $transaction = Transaction::create([
                'type' => 'expense',
                'category' => Payroll::EXPENSE_CATEGORY,
                'amount' => $payroll->net_pay,
                'date' => $parsedPaymentDate,
                'description' => $description,
                'payment_method' => $paymentMethod,
                'reference_number' => $ref,
            ]);
            $payroll->transaction_id = $transaction->id;
            $payroll->save();
        }

        return $payroll;
    }

    protected function buildExpenseDescription(Payroll $payroll): string
    {
        return sprintf(
            'Payroll %s: %s (%s) — %s',
            $payroll->payroll_number,
            $payroll->employee_name,
            $payroll->employee_role,
            $payroll->formatted_period
        );
    }

    protected function nullIfEmpty(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }
}
