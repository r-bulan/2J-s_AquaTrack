<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApproveCreditPaymentSubmissionRequest;
use App\Http\Requests\RejectCreditPaymentSubmissionRequest;
use App\Models\CreditPaymentSubmission;
use App\Services\CreditPaymentSubmissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CreditPaymentSubmissionController extends Controller
{
    public function __construct(
        protected CreditPaymentSubmissionService $submissionService
    ) {}

    /**
     * Display pending, approved, and rejected online credit payment submissions for Owner/Admin verification.
     */
    public function index(Request $request)
    {
        $status = $request->query('status', CreditPaymentSubmission::STATUS_PENDING);
        $search = $request->query('search');

        $query = CreditPaymentSubmission::with(['customer.creditLedger', 'creditPayment', 'reviewer'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        if ($status && in_array($status, [
            CreditPaymentSubmission::STATUS_PENDING,
            CreditPaymentSubmission::STATUS_APPROVED,
            CreditPaymentSubmission::STATUS_REJECTED,
        ], true)) {
            $query->where('status', $status);
        } else {
            $status = 'All';
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('submission_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhere('customer_notes', 'like', "%{$search}%");
            });
        }

        $submissions = $query->paginate(15)->withQueryString();

        $pendingCount = CreditPaymentSubmission::where('status', CreditPaymentSubmission::STATUS_PENDING)->count();
        $pendingAmount = (float) CreditPaymentSubmission::where('status', CreditPaymentSubmission::STATUS_PENDING)->sum('amount');
        $approvedCount = CreditPaymentSubmission::where('status', CreditPaymentSubmission::STATUS_APPROVED)->count();
        $approvedAmount = (float) CreditPaymentSubmission::where('status', CreditPaymentSubmission::STATUS_APPROVED)->sum('amount');
        $rejectedCount = CreditPaymentSubmission::where('status', CreditPaymentSubmission::STATUS_REJECTED)->count();

        return view('credit_payment_submissions.index', compact(
            'submissions',
            'status',
            'search',
            'pendingCount',
            'pendingAmount',
            'approvedCount',
            'approvedAmount',
            'rejectedCount'
        ));
    }

    /**
     * Approve a pending payment submission and record official repayment & finance transaction.
     */
    public function approve(ApproveCreditPaymentSubmissionRequest $request, CreditPaymentSubmission $submission)
    {
        $approved = $this->submissionService->approve(
            $submission,
            $request->user(),
            $request->validated()['owner_notes'] ?? null
        );

        $paymentNumber = $approved->creditPayment?->payment_number ?? 'Recorded';

        return back()->with(
            'success',
            "Submission {$approved->submission_number} (₱" . number_format((float) $approved->amount, 2) . ") approved! Official Payment Receipt: {$paymentNumber}."
        );
    }

    /**
     * Reject a pending payment submission with mandatory owner remarks.
     */
    public function reject(RejectCreditPaymentSubmissionRequest $request, CreditPaymentSubmission $submission)
    {
        $rejected = $this->submissionService->reject(
            $submission,
            $request->validated()['rejection_remarks'],
            $request->user()
        );

        return back()->with(
            'success',
            "Submission {$rejected->submission_number} has been rejected. Customer credit balance was not modified."
        );
    }

    /**
     * Serve uploaded proof of payment privately to authorized Admin/Owner.
     */
    public function showProof(CreditPaymentSubmission $submission)
    {
        $path = $this->submissionService->resolveSafeProofPath($submission);
        $mime = Storage::disk('local')->mimeType($path) ?: ($submission->proof_mime_type ?: 'application/octet-stream');

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
