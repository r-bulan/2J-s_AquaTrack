<?php

namespace App\Services;

use App\Models\CreditLedger;
use App\Models\CreditPaymentSubmission;
use App\Models\Customer;
use App\Models\PaymentQrCode;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreditPaymentSubmissionService
{
    public function __construct(
        protected CreditPaymentService $creditPaymentService,
        protected ActivityLogService $activityLogService
    ) {}

    /**
     * Submit an online credit payment proof for owner verification.
     * Pending submissions do NOT deduct from the credit ledger or create finance transactions.
     *
     * @throws ValidationException
     */
    public function submit(Customer $customer, array $data, UploadedFile $proofFile, User $customerUser): CreditPaymentSubmission
    {
        $ext = strtolower((string) ($proofFile->guessExtension() ?: $proofFile->getClientOriginalExtension()));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        if (!in_array($ext, $allowedExtensions, true)) {
            throw ValidationException::withMessages([
                'proof_of_payment' => ['Invalid proof file format. Allowed formats: JPG, JPEG, PNG, WEBP, or PDF.'],
            ]);
        }

        $filename = Str::uuid()->toString() . '.' . $ext;
        $storedPath = $proofFile->storeAs('credit-payment-proofs', $filename, 'local');
        if (!$storedPath) {
            throw ValidationException::withMessages([
                'proof_of_payment' => ['Failed to store uploaded proof of payment. Please try again.'],
            ]);
        }

        try {
            return DB::transaction(function () use ($customer, $data, $proofFile, $customerUser, $storedPath) {
                $ledger = CreditLedger::where('customer_id', $customer->id)
                    ->lockForUpdate()
                    ->first();

                if (!$ledger || (float) $ledger->amount_owed <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => ['You currently have no outstanding credit balance.'],
                    ]);
                }

                $amount = isset($data['amount']) ? (float) $data['amount'] : 0.0;
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => ['Payment amount must be greater than zero.'],
                    ]);
                }

                $amountStr = number_format($amount, 2, '.', '');
                $owedStr = number_format((float) $ledger->amount_owed, 2, '.', '');
                if (bccomp($amountStr, $owedStr, 2) === 1) {
                    throw ValidationException::withMessages([
                        'amount' => ['Payment amount cannot exceed your current outstanding balance.'],
                    ]);
                }

                $qrCodeId = !empty($data['payment_qr_code_id']) ? (int) $data['payment_qr_code_id'] : null;
                if ($qrCodeId !== null) {
                    $qrCode = PaymentQrCode::find($qrCodeId);
                    if (!$qrCode || !$qrCode->is_enabled) {
                        throw ValidationException::withMessages([
                            'payment_qr_code_id' => ['The selected payment option is currently unavailable or disabled.'],
                        ]);
                    }
                    $method = $qrCode->provider_name;
                } else {
                    $method = trim((string) ($data['payment_method'] ?? ''));
                    $matchesEnabledQr = $method !== '' && PaymentQrCode::where('is_enabled', true)
                        ->where('provider_name', $method)
                        ->exists();

                    if (
                        strcasecmp($method, 'Credit') === 0
                        || (!in_array($method, CreditPaymentSubmission::ONLINE_METHODS, true) && !$matchesEnabledQr)
                    ) {
                        throw ValidationException::withMessages([
                            'payment_method' => ['Please select a valid enabled online payment method.'],
                        ]);
                    }
                }

                $submissionNumber = $this->generateSubmissionNumber();
                $safeOriginalName = Str::limit(basename((string) $proofFile->getClientOriginalName()), 240, '');
                $refNumber = !empty(trim((string) ($data['reference_number'] ?? '')))
                    ? trim((string) $data['reference_number'])
                    : null;

                $submission = CreditPaymentSubmission::create([
                    'submission_number' => $submissionNumber,
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'credit_ledger_id' => $ledger->id,
                    'payment_qr_code_id' => $qrCodeId,
                    'amount' => $amount,
                    'payment_method' => $method,
                    'reference_number' => $refNumber,
                    'proof_path' => $storedPath,
                    'proof_original_name' => $safeOriginalName,
                    'proof_mime_type' => $proofFile->getMimeType() ?: $proofFile->getClientMimeType(),
                    'proof_size' => $proofFile->getSize(),
                    'customer_notes' => !empty($data['customer_notes']) ? trim((string) $data['customer_notes']) : null,
                    'status' => CreditPaymentSubmission::STATUS_PENDING,
                ]);

                $this->activityLogService->log(
                    action: 'Credit Payment Submitted',
                    entityType: 'CreditPaymentSubmission',
                    entityId: $submission->id,
                    description: sprintf(
                        'Customer %s submitted online credit payment #%s for ₱%.2f via %s (Ref: %s) [Pending Verification]',
                        $customer->name,
                        $submissionNumber,
                        $amount,
                        $method,
                        $submission->reference_number ?? 'N/A'
                    ),
                    newValues: [
                        'submission_number' => $submissionNumber,
                        'customer_id' => $customer->id,
                        'payment_qr_code_id' => $qrCodeId,
                        'amount' => $amount,
                        'payment_method' => $method,
                        'reference_number' => $submission->reference_number,
                        'status' => CreditPaymentSubmission::STATUS_PENDING,
                        'submitted_by_user_id' => $customerUser->id,
                    ]
                );

                return $submission;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPath);
            throw $e;
        }
    }

    /**
     * Owner approves a Pending online payment submission.
     * Uses row-level locks on submission and credit ledger, revalidates live balance,
     * and records official repayment + finance transaction via CreditPaymentService.
     *
     * @throws ValidationException
     */
    public function approve(CreditPaymentSubmission $submission, User $owner, ?string $ownerNotes = null): CreditPaymentSubmission
    {
        return DB::transaction(function () use ($submission, $owner, $ownerNotes) {
            $locked = CreditPaymentSubmission::where('id', $submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== CreditPaymentSubmission::STATUS_PENDING || $locked->credit_payment_id !== null) {
                throw ValidationException::withMessages([
                    'submission' => ["This payment submission has already been processed (Status: {$locked->status})."],
                ]);
            }

            $ledger = CreditLedger::where('customer_id', $locked->customer_id)
                ->lockForUpdate()
                ->first();

            if (!$ledger || (float) $ledger->amount_owed <= 0) {
                throw ValidationException::withMessages([
                    'submission' => ['Cannot approve: this customer no longer has an outstanding credit balance.'],
                ]);
            }

            $submittedStr = number_format((float) $locked->amount, 2, '.', '');
            $owedStr = number_format((float) $ledger->amount_owed, 2, '.', '');
            if (bccomp($submittedStr, $owedStr, 2) === 1) {
                throw ValidationException::withMessages([
                    'submission' => [
                        sprintf(
                            'Cannot approve: submitted amount (₱%.2f) exceeds current outstanding balance (₱%.2f).',
                            (float) $locked->amount,
                            (float) $ledger->amount_owed
                        ),
                    ],
                ]);
            }

            $customer = Customer::findOrFail($locked->customer_id);
            $noteParts = ['Verified online submission ' . $locked->submission_number];
            if (!empty(trim((string) $ownerNotes))) {
                $noteParts[] = trim((string) $ownerNotes);
            } elseif (!empty($locked->customer_notes)) {
                $noteParts[] = $locked->customer_notes;
            }

            $payment = $this->creditPaymentService->recordPayment(
                $customer,
                [
                    'amount' => (float) $locked->amount,
                    'payment_method' => $locked->payment_method,
                    'payment_date' => now()->toDateString(),
                    'reference_number' => $locked->reference_number,
                    'notes' => implode(' - ', $noteParts),
                    'idempotency_key' => 'submission-' . $locked->id,
                    'allow_custom_online_method' => true,
                ],
                $owner
            );

            $locked->update([
                'status' => CreditPaymentSubmission::STATUS_APPROVED,
                'credit_payment_id' => $payment->id,
                'reviewed_by' => $owner->id,
                'reviewed_by_name' => $owner->name,
                'reviewed_at' => now(),
                'owner_notes' => !empty(trim((string) $ownerNotes)) ? trim((string) $ownerNotes) : null,
            ]);

            $this->activityLogService->log(
                action: 'Credit Payment Submission Approved',
                entityType: 'CreditPaymentSubmission',
                entityId: $locked->id,
                description: sprintf(
                    'Approved online payment submission %s (₱%.2f via %s for %s) -> Recorded %s',
                    $locked->submission_number,
                    (float) $locked->amount,
                    $locked->payment_method,
                    $locked->customer_name,
                    $payment->payment_number
                ),
                oldValues: ['status' => CreditPaymentSubmission::STATUS_PENDING],
                newValues: [
                    'status' => CreditPaymentSubmission::STATUS_APPROVED,
                    'credit_payment_id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                    'reviewed_by' => $owner->name,
                ]
            );

            return $locked->fresh(['creditPayment', 'customer', 'creditLedger']);
        });
    }

    /**
     * Owner rejects a Pending online payment submission with mandatory remarks.
     * Does NOT modify customer credit balance or create finance transactions.
     *
     * @throws ValidationException
     */
    public function reject(CreditPaymentSubmission $submission, string $remarks, User $owner): CreditPaymentSubmission
    {
        return DB::transaction(function () use ($submission, $remarks, $owner) {
            $locked = CreditPaymentSubmission::where('id', $submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== CreditPaymentSubmission::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'submission' => ["Only pending payment submissions can be rejected (Current status: {$locked->status})."],
                ]);
            }

            $trimmedRemarks = trim($remarks);
            $locked->update([
                'status' => CreditPaymentSubmission::STATUS_REJECTED,
                'rejection_remarks' => $trimmedRemarks,
                'reviewed_by' => $owner->id,
                'reviewed_by_name' => $owner->name,
                'reviewed_at' => now(),
            ]);

            $this->activityLogService->log(
                action: 'Credit Payment Submission Rejected',
                entityType: 'CreditPaymentSubmission',
                entityId: $locked->id,
                description: sprintf(
                    'Rejected online payment submission %s (₱%.2f for %s). Remarks: %s',
                    $locked->submission_number,
                    (float) $locked->amount,
                    $locked->customer_name,
                    $trimmedRemarks
                ),
                oldValues: ['status' => CreditPaymentSubmission::STATUS_PENDING],
                newValues: [
                    'status' => CreditPaymentSubmission::STATUS_REJECTED,
                    'rejection_remarks' => $trimmedRemarks,
                    'reviewed_by' => $owner->name,
                ]
            );

            return $locked->fresh();
        });
    }

    /**
     * Validate and resolve a safe private proof file path on the 'local' disk.
     */
    public function resolveSafeProofPath(CreditPaymentSubmission $submission): string
    {
        $path = (string) $submission->proof_path;

        if (
            $path === ''
            || !str_starts_with($path, 'credit-payment-proofs/')
            || str_contains($path, '..')
            || str_contains($path, "\0")
            || !Storage::disk('local')->exists($path)
        ) {
            abort(404, 'Proof of payment file not found.');
        }

        return $path;
    }

    protected function generateSubmissionNumber(): string
    {
        do {
            $number = 'CPSUB-' . date('Ymd') . '-' . strtoupper(Str::random(5));
        } while (CreditPaymentSubmission::where('submission_number', $number)->exists());

        return $number;
    }
}
