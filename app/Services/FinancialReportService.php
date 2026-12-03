<?php

namespace App\Services;

use App\Models\CreditLedger;
use App\Models\CreditPayment;
use App\Models\Order;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;

class FinancialReportService
{
    /**
     * Resolve date range from custom parameters or standard periods (day, week, month, year).
     *
     * @return array{0: string, 1: string, 2: string, 3: string} [startDate, endDate, periodLabel, period]
     */
    public function resolveDateRange(Request $request, string $defaultPeriod = 'month'): array
    {
        if ($request->filled('start_date') || $request->filled('end_date') || $request->has('start_date') || $request->has('end_date') || $request->query('period') === 'custom') {
            $validated = $request->validate([
                'start_date' => ['required', 'date'],
                'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            ], [
                'start_date.required' => 'The start date is required.',
                'start_date.date' => 'The start date must be a valid date.',
                'end_date.required' => 'The end date is required.',
                'end_date.date' => 'The end date must be a valid date.',
                'end_date.after_or_equal' => 'The end date must be on or after the start date.',
            ]);

            $start = Carbon::parse($validated['start_date'])->toDateString();
            $end = Carbon::parse($validated['end_date'])->toDateString();
            $label = sprintf(
                'Custom Range (%s to %s)',
                Carbon::parse($start)->format('M d, Y'),
                Carbon::parse($end)->format('M d, Y')
            );

            return [$start, $end, $label, 'custom'];
        }

        $period = $request->query('period', $defaultPeriod);
        $today = now()->startOfDay();

        return match ($period) {
            'day' => [
                $today->toDateString(),
                $today->toDateString(),
                'Today (Daily Summary)',
                'day',
            ],
            'week' => [
                now()->subDays(6)->toDateString(),
                $today->toDateString(),
                'Past 7 Days (Weekly Summary)',
                'week',
            ],
            'year' => [
                now()->subDays(364)->toDateString(),
                $today->toDateString(),
                'Past 365 Days (Yearly Summary)',
                'year',
            ],
            default => [
                now()->subDays(29)->toDateString(),
                $today->toDateString(),
                'Past 30 Days (Monthly Summary)',
                'month',
            ],
        };
    }

    /**
     * Validate and resolve report transaction filter type.
     *
     * @return array{0: string, 1: string} [type, label]
     */
    public function resolveReportType(Request $request): array
    {
        $rawType = $request->query('type');

        if ($rawType !== null && $rawType !== '') {
            $validated = $request->validate([
                'type' => ['in:all,income,expense'],
            ], [
                'type.in' => 'The selected report filter type is invalid.',
            ]);
            $type = $validated['type'];
        } else {
            $type = 'all';
        }

        $label = match ($type) {
            'income' => 'Income Only',
            'expense' => 'Expenses Only',
            default => 'All Transactions',
        };

        return [$type, $label];
    }

    /**
     * Compute cash-basis financial summary, cash flow breakdown, payment channel summary,
     * and uncollected receivables distinction for a given date range.
     */
    public function getFinancialSummary(string $startDate, string $endDate, string $sortDirection = 'desc'): array
    {
        $direction = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';

        $transactions = Transaction::with(['order', 'creditPayment'])
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', $direction)
            ->orderBy('id', $direction)
            ->get();

        // Partition transactions cleanly on a cash-collected basis (no double-counting credit deliveries with repayments)
        $collectedSalesLogs = $transactions->filter(function ($tx) {
            return $tx->type === 'income'
                && strcasecmp((string) $tx->payment_method, 'Credit') !== 0
                && $tx->category !== 'Debt Collection';
        })->values();

        $creditCollectionLogs = $transactions->filter(function ($tx) {
            return $tx->type === 'income'
                && $tx->category === 'Debt Collection'
                && strcasecmp((string) $tx->payment_method, 'Credit') !== 0;
        })->values();

        $creditSalesLogs = $transactions->filter(function ($tx) {
            return $tx->type === 'income'
                && strcasecmp((string) $tx->payment_method, 'Credit') === 0;
        })->values();

        $salesLogs = $transactions->filter(function ($tx) {
            return $tx->type === 'income'
                && strcasecmp((string) $tx->payment_method, 'Credit') !== 0;
        })->values();

        $expenseLogs = $transactions->filter(function ($tx) {
            return $tx->type === 'expense';
        })->values();

        $cashOutflowLogs = $transactions->filter(function ($tx) {
            return $tx->type === 'expense'
                && strcasecmp((string) $tx->payment_method, 'Credit') !== 0;
        })->values();

        // Safety net for any legacy/unlinked CreditPayment rows without a transaction_id (never double-counts linked ones)
        $unlinkedCreditPayments = CreditPayment::whereNull('transaction_id')
            ->whereBetween('payment_date', [$startDate, $endDate])
            ->get();

        $collectedSalesStr = $this->sumBc($collectedSalesLogs, 'amount');
        $linkedCollectionsStr = $this->sumBc($creditCollectionLogs, 'amount');
        $unlinkedCollectionsStr = $this->sumBc($unlinkedCreditPayments, 'amount');
        $creditCollectionsStr = bcadd($linkedCollectionsStr, $unlinkedCollectionsStr, 2);

        $totalCashInflowsStr = bcadd($collectedSalesStr, $creditCollectionsStr, 2);
        $totalCashOutflowsStr = $this->sumBc($cashOutflowLogs, 'amount');
        $netCashFlowStr = bcsub($totalCashInflowsStr, $totalCashOutflowsStr, 2);

        $totalExpenseStr = $this->sumBc($expenseLogs, 'amount');
        $netProfitStr = bcsub($totalCashInflowsStr, $totalExpenseStr, 2);
        $creditSalesStr = $this->sumBc($creditSalesLogs, 'amount');

        // Live receivables & unpaid orders distinction (not included in collected cash inflows)
        $outstandingCreditTotal = (float) CreditLedger::where('amount_owed', '>', 0)->sum('amount_owed');
        $outstandingCreditCount = CreditLedger::where('amount_owed', '>', 0)->count();

        $unpaidOrdersQuery = Order::where('payment_status', 'Unpaid')
            ->whereNotIn('status', ['Cancelled', 'Delivery Failed']);
        $unpaidOrdersTotal = (float) (clone $unpaidOrdersQuery)->sum('total_amount');
        $unpaidOrdersCount = (clone $unpaidOrdersQuery)->count();

        // Payment channel breakdown for actual cash inflows & outflows (excluding 'Credit')
        $paymentChannels = [];
        $standardMethods = ['Cash', 'GCash', 'Maya', 'Bank Transfer'];

        foreach ($standardMethods as $method) {
            $paymentChannels[$method] = [
                'inflow' => '0.00',
                'outflow' => '0.00',
            ];
        }

        foreach ($salesLogs as $tx) {
            $method = $tx->payment_method ?: 'Cash';
            if (!isset($paymentChannels[$method])) {
                $paymentChannels[$method] = ['inflow' => '0.00', 'outflow' => '0.00'];
            }
            $paymentChannels[$method]['inflow'] = bcadd($paymentChannels[$method]['inflow'], number_format((float) $tx->amount, 2, '.', ''), 2);
        }

        foreach ($cashOutflowLogs as $tx) {
            $method = $tx->payment_method ?: 'Cash';
            if (!isset($paymentChannels[$method])) {
                $paymentChannels[$method] = ['inflow' => '0.00', 'outflow' => '0.00'];
            }
            $paymentChannels[$method]['outflow'] = bcadd($paymentChannels[$method]['outflow'], number_format((float) $tx->amount, 2, '.', ''), 2);
        }

        foreach ($unlinkedCreditPayments as $cp) {
            $method = $cp->payment_method ?: 'Cash';
            if (!isset($paymentChannels[$method])) {
                $paymentChannels[$method] = ['inflow' => '0.00', 'outflow' => '0.00'];
            }
            $paymentChannels[$method]['inflow'] = bcadd($paymentChannels[$method]['inflow'], number_format((float) $cp->amount, 2, '.', ''), 2);
        }

        $formattedChannels = [];
        foreach ($paymentChannels as $method => $totals) {
            $inflowFloat = (float) $totals['inflow'];
            $outflowFloat = (float) $totals['outflow'];
            $netFloat = (float) bcsub($totals['inflow'], $totals['outflow'], 2);

            if (in_array($method, $standardMethods, true) || $inflowFloat > 0 || $outflowFloat > 0) {
                $formattedChannels[$method] = [
                    'inflow' => $inflowFloat,
                    'outflow' => $outflowFloat,
                    'net' => $netFloat,
                ];
            }
        }

        // Daily cash flow aggregation
        $dailyBuckets = [];
        $ensureBucket = function (string $date) use (&$dailyBuckets): void {
            if (!isset($dailyBuckets[$date])) {
                $dailyBuckets[$date] = [
                    'date' => $date,
                    'collected_sales' => '0.00',
                    'credit_collections' => '0.00',
                    'inflow' => '0.00',
                    'outflow' => '0.00',
                ];
            }
        };

        foreach ($salesLogs as $tx) {
            $d = $tx->date->toDateString();
            $ensureBucket($d);
            $amt = number_format((float) $tx->amount, 2, '.', '');

            if ($tx->category === 'Debt Collection') {
                $dailyBuckets[$d]['credit_collections'] = bcadd($dailyBuckets[$d]['credit_collections'], $amt, 2);
            } else {
                $dailyBuckets[$d]['collected_sales'] = bcadd($dailyBuckets[$d]['collected_sales'], $amt, 2);
            }
            $dailyBuckets[$d]['inflow'] = bcadd($dailyBuckets[$d]['inflow'], $amt, 2);
        }

        foreach ($unlinkedCreditPayments as $cp) {
            $d = $cp->payment_date->toDateString();
            $ensureBucket($d);
            $amt = number_format((float) $cp->amount, 2, '.', '');
            $dailyBuckets[$d]['credit_collections'] = bcadd($dailyBuckets[$d]['credit_collections'], $amt, 2);
            $dailyBuckets[$d]['inflow'] = bcadd($dailyBuckets[$d]['inflow'], $amt, 2);
        }

        foreach ($cashOutflowLogs as $tx) {
            $d = $tx->date->toDateString();
            $ensureBucket($d);
            $amt = number_format((float) $tx->amount, 2, '.', '');
            $dailyBuckets[$d]['outflow'] = bcadd($dailyBuckets[$d]['outflow'], $amt, 2);
        }

        if ($direction === 'asc') {
            ksort($dailyBuckets);
        } else {
            krsort($dailyBuckets);
        }

        $dailyCashFlow = [];
        foreach ($dailyBuckets as $row) {
            $dailyCashFlow[] = [
                'date' => $row['date'],
                'collected_sales' => (float) $row['collected_sales'],
                'credit_collections' => (float) $row['credit_collections'],
                'inflow' => (float) $row['inflow'],
                'outflow' => (float) $row['outflow'],
                'net' => (float) bcsub($row['inflow'], $row['outflow'], 2),
            ];
        }

        return [
            'salesLogs' => $salesLogs,
            'collectedSalesLogs' => $collectedSalesLogs,
            'creditCollectionLogs' => $creditCollectionLogs,
            'creditSalesLogs' => $creditSalesLogs,
            'expenseLogs' => $expenseLogs,
            'cashOutflowLogs' => $cashOutflowLogs,
            'collectedSalesTotal' => (float) $collectedSalesStr,
            'creditCollectionsTotal' => (float) $creditCollectionsStr,
            'creditCollectionsCount' => $creditCollectionLogs->count() + $unlinkedCreditPayments->count(),
            'totalCashInflows' => (float) $totalCashInflowsStr,
            'totalCashOutflows' => (float) $totalCashOutflowsStr,
            'netCashFlow' => (float) $netCashFlowStr,
            'totalIncome' => (float) $totalCashInflowsStr,
            'totalExpense' => (float) $totalExpenseStr,
            'netProfit' => (float) $netProfitStr,
            'creditSalesTotal' => (float) $creditSalesStr,
            'creditSalesCount' => $creditSalesLogs->count(),
            'outstandingCreditTotal' => $outstandingCreditTotal,
            'outstandingCreditCount' => $outstandingCreditCount,
            'unpaidOrdersTotal' => $unpaidOrdersTotal,
            'unpaidOrdersCount' => $unpaidOrdersCount,
            'paymentChannels' => $formattedChannels,
            'dailyCashFlow' => $dailyCashFlow,
        ];
    }

    /**
     * Format currency cleanly with negative sign placed before the currency symbol.
     */
    public static function formatCurrency(float $amount, string $symbol = '₱'): string
    {
        $prefix = $amount < 0 ? '-' : '';
        return $prefix . $symbol . number_format(abs($amount), 2);
    }

    /**
     * Sum a numeric field across a collection using BCMath with scale 2.
     */
    protected function sumBc(iterable $items, string $field): string
    {
        $total = '0.00';
        foreach ($items as $item) {
            $value = number_format((float) $item->{$field}, 2, '.', '');
            $total = bcadd($total, $value, 2);
        }

        return $total;
    }
}
