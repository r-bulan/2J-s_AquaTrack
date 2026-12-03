<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTransactionRequest;
use App\Models\Transaction;
use App\Services\ActivityLogService;
use App\Services\FinancialReportService;
use Illuminate\Http\Request;

class FinanceController extends Controller
{
    public function __construct(
        protected ActivityLogService $activityLogService,
        protected FinancialReportService $financialReportService
    ) {}

    public function index(Request $request)
    {
        $typeFilter = $request->query('type');
        $search = $request->query('search');

        // All-Time Cash-Collected Stats (exclude non-cash 'Credit' order deliveries to prevent double-counting with Debt Collection repayments)
        $totalIncome = (float) Transaction::where('type', 'income')
            ->where('payment_method', '!=', 'Credit')
            ->sum('amount');
        $totalExpenses = (float) Transaction::where('type', 'expense')->sum('amount');
        $netProfit = (float) bcsub(
            number_format($totalIncome, 2, '.', ''),
            number_format($totalExpenses, 2, '.', ''),
            2
        );

        // 30-Day Cash Flow & Receivables Overview
        $cashFlowPeriodStart = now()->subDays(29)->toDateString();
        $cashFlowPeriodEnd = now()->toDateString();
        $cashFlowSummary = $this->financialReportService->getFinancialSummary($cashFlowPeriodStart, $cashFlowPeriodEnd, 'desc');

        $cashFlowInflows = $cashFlowSummary['totalCashInflows'];
        $cashFlowOutflows = $cashFlowSummary['totalCashOutflows'];
        $cashFlowNet = $cashFlowSummary['netCashFlow'];
        $collectedSalesTotal = $cashFlowSummary['collectedSalesTotal'];
        $creditCollectionsTotal = $cashFlowSummary['creditCollectionsTotal'];
        $outstandingCreditTotal = $cashFlowSummary['outstandingCreditTotal'];
        $outstandingCreditCount = $cashFlowSummary['outstandingCreditCount'];
        $unpaidOrdersTotal = $cashFlowSummary['unpaidOrdersTotal'];
        $unpaidOrdersCount = $cashFlowSummary['unpaidOrdersCount'];

        // 6-Month Chart Data (Cash-collected basis)
        $sixMonthLabels = [];
        $sixMonthIncome = [];
        $sixMonthExpenses = [];

        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $sixMonthLabels[] = $month->format('M Y');

            $start = $month->copy()->startOfMonth()->toDateString();
            $end = $month->copy()->endOfMonth()->toDateString();

            $income = (float) Transaction::where('type', 'income')
                ->where('payment_method', '!=', 'Credit')
                ->whereBetween('date', [$start, $end])
                ->sum('amount');

            $expense = (float) Transaction::where('type', 'expense')
                ->whereBetween('date', [$start, $end])
                ->sum('amount');

            $sixMonthIncome[] = $income;
            $sixMonthExpenses[] = $expense;
        }

        // Expense Breakdown by Category (Donut Chart)
        $expenseCategories = Transaction::where('type', 'expense')
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->pluck('total', 'category')
            ->toArray();

        // Transactions Table
        $query = Transaction::with(['creditPayment', 'payroll'])->orderBy('date', 'desc')->orderBy('id', 'desc');

        if ($typeFilter && in_array($typeFilter, ['income', 'expense'])) {
            $query->where('type', $typeFilter);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }

        $transactions = $query->paginate(15)->withQueryString();

        return view('finance.index', compact(
            'totalIncome',
            'totalExpenses',
            'netProfit',
            'cashFlowInflows',
            'cashFlowOutflows',
            'cashFlowNet',
            'collectedSalesTotal',
            'creditCollectionsTotal',
            'outstandingCreditTotal',
            'outstandingCreditCount',
            'unpaidOrdersTotal',
            'unpaidOrdersCount',
            'sixMonthLabels',
            'sixMonthIncome',
            'sixMonthExpenses',
            'expenseCategories',
            'transactions',
            'typeFilter',
            'search'
        ));
    }

    public function store(StoreTransactionRequest $request)
    {
        $transaction = Transaction::create($request->validated());

        $this->activityLogService->log(
            action: 'Transaction Created',
            entityType: 'Transaction',
            entityId: $transaction->id,
            description: sprintf('Recorded manual %s of ₱%.2f (%s: %s)', $transaction->type, $transaction->amount, $transaction->category, $transaction->description),
            newValues: $transaction->toArray()
        );

        return redirect()->route('finance.index')->with('success', ucfirst($transaction->type) . " transaction of ₱" . number_format($transaction->amount, 2) . " recorded!");
    }
}
