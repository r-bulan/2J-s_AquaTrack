<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCreditPaymentRequest;
use App\Models\CreditPayment;
use App\Models\CreditPaymentSubmission;
use App\Models\Customer;
use App\Services\CreditPaymentService;
use Illuminate\Http\Request;

class CreditPaymentController extends Controller
{
    public function __construct(
        protected CreditPaymentService $creditPaymentService
    ) {}

    /**
     * Display credit payment history log for Admin/Owner.
     */
    public function index(Request $request)
    {
        $search = $request->query('search');
        $method = $request->query('method');
        $date = $request->query('date');

        $query = CreditPayment::with(['customer', 'recorder', 'transaction'])
            ->orderBy('payment_date', 'desc')
            ->orderBy('id', 'desc');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('payment_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        if ($method) {
            $query->where('payment_method', $method);
        }

        if ($date) {
            $query->whereDate('payment_date', $date);
        }

        $payments = $query->paginate(15)->withQueryString();

        $totalCollected = (float) CreditPayment::sum('amount');
        $todayCollected = (float) CreditPayment::whereDate('payment_date', now()->toDateString())->sum('amount');
        $pendingSubmissionsCount = CreditPaymentSubmission::where('status', CreditPaymentSubmission::STATUS_PENDING)->count();

        return view('credit_payments.index', compact(
            'payments',
            'search',
            'method',
            'date',
            'totalCollected',
            'todayCollected',
            'pendingSubmissionsCount'
        ));
    }

    /**
     * Store a new credit payment for a customer.
     */
    public function store(StoreCreditPaymentRequest $request, Customer $customer)
    {
        $payment = $this->creditPaymentService->recordPayment(
            $customer,
            $request->validated(),
            $request->user()
        );

        $remaining = (float) $payment->remaining_balance;
        $statusMsg = $remaining <= 0
            ? "Payment of ₱" . number_format($payment->amount, 2) . " recorded. Customer debt is now fully settled!"
            : "Payment of ₱" . number_format($payment->amount, 2) . " recorded. Remaining balance: ₱" . number_format($remaining, 2);

        return back()->with('success', $statusMsg);
    }

    /**
     * Get payment history for a customer (JSON for AJAX or customer profile).
     */
    public function customerHistory(Customer $customer)
    {
        $payments = $customer->creditPayments()
            ->with('recorder')
            ->get();

        return response()->json([
            'customer' => $customer->only(['id', 'name']),
            'current_balance' => (float) ($customer->creditLedger?->amount_owed ?? 0),
            'status' => $customer->creditLedger?->status ?? 'Settled',
            'payments' => $payments,
        ]);
    }
}
