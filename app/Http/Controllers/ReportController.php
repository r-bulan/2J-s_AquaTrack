<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\FinancialReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        protected FinancialReportService $financialReportService
    ) {}

    public function index(Request $request)
    {
        [$startDate, $endDate, $periodLabel, $period] = $this->financialReportService->resolveDateRange($request);
        [$reportType, $reportTypeLabel] = $this->financialReportService->resolveReportType($request);

        $summary = $this->financialReportService->getFinancialSummary($startDate, $endDate, 'desc');

        return view('reports.index', array_merge($summary, [
            'period' => $period,
            'periodLabel' => $periodLabel,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'reportType' => $reportType,
            'reportTypeLabel' => $reportTypeLabel,
        ]));
    }

    public function exportPdf(Request $request)
    {
        [$startDate, $endDate, $periodLabel, $period] = $this->financialReportService->resolveDateRange($request);
        [$reportType, $reportTypeLabel] = $this->financialReportService->resolveReportType($request);

        $summary = $this->financialReportService->getFinancialSummary($startDate, $endDate, 'asc');

        $salesLogs = $reportType === 'expense' ? collect([]) : $summary['salesLogs'];
        $expenseLogs = $reportType === 'income' ? collect([]) : $summary['expenseLogs'];
        $generatedAt = now()->format('F d, Y h:i A');

        $pdf = Pdf::loadView('reports.pdf', array_merge($summary, [
            'period' => $period,
            'periodLabel' => $periodLabel,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'reportType' => $reportType,
            'reportTypeLabel' => $reportTypeLabel,
            'salesLogs' => $salesLogs,
            'expenseLogs' => $expenseLogs,
            'generatedAt' => $generatedAt,
        ]));

        $filename = 'twojs_report_' . $reportType . '_' . str_replace('-', '', $startDate) . '_' . str_replace('-', '', $endDate) . '.pdf';

        return $pdf->download($filename);
    }

    public function exportSalesCsv(Request $request): StreamedResponse
    {
        [$startDate, $endDate] = $this->financialReportService->resolveDateRange($request);

        $transactions = Transaction::where('type', 'income')
            ->where('payment_method', '!=', 'Credit')
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $filename = 'sales_log_' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($transactions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Date', 'Trans #', 'Type', 'Category', 'Payment Method', 'Reference #', 'Description', 'Amount']);

            foreach ($transactions as $tx) {
                fputcsv($handle, [
                    $tx->date->format('Y-m-d'),
                    'TXN-' . str_pad($tx->id, 5, '0', STR_PAD_LEFT),
                    'Income',
                    $tx->category,
                    $tx->payment_method,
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
        [$startDate, $endDate] = $this->financialReportService->resolveDateRange($request);

        $transactions = Transaction::where('type', 'expense')
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $filename = 'expense_log_' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($transactions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Date', 'Trans #', 'Type', 'Category', 'Payment Method', 'Reference #', 'Description', 'Amount']);

            foreach ($transactions as $tx) {
                fputcsv($handle, [
                    $tx->date->format('Y-m-d'),
                    'TXN-' . str_pad($tx->id, 5, '0', STR_PAD_LEFT),
                    'Expense',
                    $tx->category,
                    $tx->payment_method,
                    $tx->reference_number ?: 'N/A',
                    $tx->description,
                    number_format($tx->amount, 2, '.', ''),
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
