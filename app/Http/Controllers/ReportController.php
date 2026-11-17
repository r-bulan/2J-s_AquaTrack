<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        [$startDate, $endDate, $periodLabel, $period] = $this->resolveDateRange($request);

        $salesLogs = Transaction::where('type', 'income')
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $expenseLogs = Transaction::where('type', 'expense')
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $totalIncome = (float) $salesLogs->sum('amount');
        $totalExpense = (float) $expenseLogs->sum('amount');
        $netProfit = $totalIncome - $totalExpense;

        return view('reports.index', compact(
            'period',
            'periodLabel',
            'startDate',
            'endDate',
            'salesLogs',
            'expenseLogs',
            'totalIncome',
            'totalExpense',
            'netProfit'
        ));
    }

    public function exportPdf(Request $request)
    {
        [$startDate, $endDate, $periodLabel, $period] = $this->resolveDateRange($request);

        $salesLogs = Transaction::where('type', 'income')
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $expenseLogs = Transaction::where('type', 'expense')
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $totalIncome = (float) $salesLogs->sum('amount');
        $totalExpense = (float) $expenseLogs->sum('amount');
        $netProfit = $totalIncome - $totalExpense;
        $generatedAt = now()->format('F d, Y h:i A');

        $pdf = Pdf::loadView('reports.pdf', compact(
            'periodLabel',
            'startDate',
            'endDate',
            'salesLogs',
            'expenseLogs',
            'totalIncome',
            'totalExpense',
            'netProfit',
            'generatedAt'
        ));

        $filename = 'twojs_report_' . str_replace('-', '', $startDate) . '_' . str_replace('-', '', $endDate) . '.pdf';

        return $pdf->download($filename);
    }

    public function exportSalesCsv(Request $request): StreamedResponse
    {
        [$startDate, $endDate] = $this->resolveDateRange($request);

        $transactions = Transaction::where('type', 'income')
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $filename = 'sales_log_' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($transactions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Date', 'Trans #', 'Type', 'Category', 'Reference #', 'Description', 'Amount']);

            foreach ($transactions as $tx) {
                fputcsv($handle, [
                    $tx->date->format('Y-m-d'),
                    'TXN-' . str_pad($tx->id, 5, '0', STR_PAD_LEFT),
                    'Income',
                    $tx->category,
                    $tx->reference_number ?: 'N/A',
                    $tx->description,
                    number_format($tx->amount, 2, '.', ''),
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportExpenseCsv(Request $request): StreamedResponse
    {
        [$startDate, $endDate] = $this->resolveDateRange($request);

        $transactions = Transaction::where('type', 'expense')
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $filename = 'expense_log_' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($transactions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Date', 'Trans #', 'Type', 'Category', 'Reference #', 'Description', 'Amount']);

            foreach ($transactions as $tx) {
                fputcsv($handle, [
                    $tx->date->format('Y-m-d'),
                    'TXN-' . str_pad($tx->id, 5, '0', STR_PAD_LEFT),
                    'Expense',
                    $tx->category,
                    $tx->reference_number ?: 'N/A',
                    $tx->description,
                    number_format($tx->amount, 2, '.', ''),
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Resolve date range from custom parameters or standard rolling periods.
     *
     * @param Request $request
     * @return array [startDate, endDate, periodLabel, period]
     */
    protected function resolveDateRange(Request $request): array
    {
        // Check if custom date range parameters are provided or custom period requested
        if ($request->has('start_date') || $request->has('end_date') || $request->query('period') === 'custom') {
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
            $label = sprintf('Custom Range (%s to %s)', Carbon::parse($start)->format('M d, Y'), Carbon::parse($end)->format('M d, Y'));

            return [$start, $end, $label, 'custom'];
        }

        $period = $request->query('period', 'month');
        $today = now()->startOfDay();

        return match ($period) {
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
}
