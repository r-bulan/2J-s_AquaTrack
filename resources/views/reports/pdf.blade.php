@php
    $reportType = $reportType ?? 'all';
    $reportTypeLabel = $reportTypeLabel ?? 'All Transactions';
    $collectedSalesTotal = $collectedSalesTotal ?? ($totalIncome ?? 0);
    $creditCollectionsTotal = $creditCollectionsTotal ?? 0;
    $creditCollectionsCount = $creditCollectionsCount ?? 0;
    $totalCashInflows = $totalCashInflows ?? ($totalIncome ?? 0);
    $totalCashOutflows = $totalCashOutflows ?? ($totalExpense ?? 0);
    $netCashFlow = $netCashFlow ?? ($netProfit ?? ($totalCashInflows - $totalCashOutflows));
    $creditSalesTotal = $creditSalesTotal ?? 0;
    $outstandingCreditTotal = $outstandingCreditTotal ?? 0;
    $unpaidOrdersTotal = $unpaidOrdersTotal ?? 0;

    $fmt = function (float $val): string {
        $prefix = $val < 0 ? '-' : '';
        return $prefix . 'PHP ' . number_format(abs($val), 2);
    };
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Two J’s Water Station - Financial Summary Report</title>
    <style>
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            color: #1e293b;
            font-size: 10px;
            line-height: 1.4;
            margin: 0;
            padding: 20px;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #2563eb;
            padding-bottom: 12px;
            margin-bottom: 15px;
        }
        .header h1 {
            margin: 0;
            font-size: 18px;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .header h2 {
            margin: 4px 0 0 0;
            font-size: 11.5px;
            color: #2563eb;
            font-weight: normal;
        }
        .meta {
            margin-bottom: 15px;
            font-size: 10px;
            color: #475569;
        }
        .meta table {
            width: 100%;
        }
        .summary-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px;
            margin-bottom: 18px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }
        .summary-table td {
            padding: 4px 8px;
            font-size: 10.5px;
        }
        .summary-table .label {
            color: #475569;
            width: 55%;
        }
        .summary-table .value {
            font-weight: bold;
            text-align: right;
        }
        .receivables-note {
            margin-top: 8px;
            padding-top: 6px;
            border-top: 1px dashed #cbd5e1;
            font-size: 9px;
            color: #64748b;
        }
        .section-title {
            font-size: 11px;
            font-weight: bold;
            color: #0f172a;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 4px;
            margin-top: 15px;
            margin-bottom: 8px;
            text-transform: uppercase;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        table.data-table th {
            background-color: #f1f5f9;
            color: #475569;
            font-weight: bold;
            font-size: 8.5px;
            text-transform: uppercase;
            padding: 6px 5px;
            border: 1px solid #e2e8f0;
            text-align: left;
        }
        table.data-table td {
            padding: 5px 5px;
            border: 1px solid #e2e8f0;
            font-size: 9px;
            word-break: break-word;
        }
        .text-right {
            text-align: right;
        }
        .footer {
            margin-top: 25px;
            padding-top: 10px;
            border-top: 1px solid #e2e8f0;
            font-size: 8.5px;
            color: #94a3b8;
            text-align: center;
        }
        .income-text {
            color: #059669;
        }
        .expense-text {
            color: #e11d48;
        }
        .net-text {
            color: #1d4ed8;
        }
        .ref-badge {
            font-family: monospace;
            font-size: 8.5px;
            color: #334155;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Two J’s Water Station</h1>
        <h2>Financial Statement &amp; Cash Flow Report — {{ $reportTypeLabel }} ({{ $periodLabel }})</h2>
    </div>

    <div class="meta">
        <table>
            <tr>
                <td>
                    <strong>Selected Start Date:</strong> {{ \Carbon\Carbon::parse($startDate)->format('F d, Y') }}<br>
                    <strong>Selected End Date:</strong> {{ \Carbon\Carbon::parse($endDate)->format('F d, Y') }}
                </td>
                <td style="text-align: right; vertical-align: top;">
                    <strong>Report Filter:</strong> {{ $reportTypeLabel }}<br>
                    <strong>Date Generated:</strong> {{ $generatedAt }}
                </td>
            </tr>
        </table>
    </div>

    <!-- Financial & Cash Flow Summary Box (Adapts to selected filter) -->
    <div class="summary-box">
        <table class="summary-table">
            @if ($reportType === 'all')
                <tr>
                    <td class="label">Collected Water Sales &amp; Other Income:</td>
                    <td class="value income-text">{{ $fmt((float) $collectedSalesTotal) }}</td>
                </tr>
                <tr>
                    <td class="label">Credit Collections (Debt Repayments, {{ $creditCollectionsCount }} payment(s)):</td>
                    <td class="value income-text">{{ $fmt((float) $creditCollectionsTotal) }}</td>
                </tr>
                <tr>
                    <td class="label" style="font-weight: bold; color: #065f46;">Total Cash Inflows (Collected Income):</td>
                    <td class="value income-text">{{ $fmt((float) $totalCashInflows) }}</td>
                </tr>
                <tr>
                    <td class="label" style="font-weight: bold; color: #9f1239;">Total Cash Outflows (Operating Expenses):</td>
                    <td class="value expense-text">-{{ $fmt((float) $totalCashOutflows) }}</td>
                </tr>
                <tr style="border-top: 1px solid #cbd5e1;">
                    <td class="label" style="font-weight: bold; color: #0f172a;">Net Cash Flow / Net Operating Income:</td>
                    <td class="value" style="font-size: 12.5px; color: {{ $netCashFlow >= 0 ? '#059669' : '#e11d48' }};">
                        {{ $fmt((float) $netCashFlow) }}
                    </td>
                </tr>
            @elseif ($reportType === 'income')
                <tr>
                    <td class="label">Collected Water Sales &amp; Other Income:</td>
                    <td class="value income-text">{{ $fmt((float) $collectedSalesTotal) }}</td>
                </tr>
                <tr>
                    <td class="label">Credit Collections (Debt Repayments, {{ $creditCollectionsCount }} payment(s)):</td>
                    <td class="value income-text">{{ $fmt((float) $creditCollectionsTotal) }}</td>
                </tr>
                <tr style="border-top: 1px solid #cbd5e1;">
                    <td class="label" style="font-weight: bold; color: #0f172a;">Total Income / Cash Inflows:</td>
                    <td class="value income-text" style="font-size: 12.5px;">{{ $fmt((float) $totalCashInflows) }}</td>
                </tr>
            @elseif ($reportType === 'expense')
                <tr>
                    <td class="label">Expense Transactions Count:</td>
                    <td class="value" style="color: #475569;">{{ $expenseLogs->count() }}</td>
                </tr>
                <tr style="border-top: 1px solid #cbd5e1;">
                    <td class="label" style="font-weight: bold; color: #0f172a;">Total Operating Expenses / Cash Outflows:</td>
                    <td class="value expense-text" style="font-size: 12.5px;">{{ $fmt((float) $totalExpense) }}</td>
                </tr>
            @endif
        </table>

        @if ($reportType !== 'expense')
            <div class="receivables-note">
                <strong>Non-Cash Receivables (Excluded from Cash Inflows):</strong>
                Credit-Term Sales in Period: {{ $fmt((float) $creditSalesTotal) }} |
                Current Outstanding Credit (Utang): {{ $fmt((float) $outstandingCreditTotal) }} |
                Unpaid Active Orders: {{ $fmt((float) $unpaidOrdersTotal) }}
            </div>
        @endif
    </div>

    @if ($reportType === 'all' || $reportType === 'income')
        <!-- Income & Cash Collections Log -->
        <div class="section-title">{{ $reportType === 'all' ? 'I. ' : '' }}Income &amp; Cash Collections Details</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 11%;">Date</th>
                    <th style="width: 13%;">Trans #</th>
                    <th style="width: 15%;">Reference #</th>
                    <th style="width: 15%;">Category</th>
                    <th style="width: 10%;">Method</th>
                    <th style="width: 22%;">Description</th>
                    <th style="width: 14%;" class="text-right">Amount (PHP)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($salesLogs as $tx)
                    <tr>
                        <td>{{ $tx->date->format('Y-m-d') }}</td>
                        <td class="ref-badge">#TXN-{{ str_pad($tx->id, 5, '0', STR_PAD_LEFT) }}</td>
                        <td class="ref-badge">{{ $tx->reference_number ?: 'N/A' }}</td>
                        <td>{{ $tx->category }}</td>
                        <td>{{ $tx->payment_method }}</td>
                        <td>
                            {{ $tx->description ?: '-' }}
                            @if ($tx->order_id)
                                (Order #{{ $tx->order_id }})
                            @endif
                        </td>
                        <td class="text-right income-text">{{ number_format($tx->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: #94a3b8; padding: 12px;">No income or collection records found for this period.</td>
                    </tr>
                @endforelse
                @if ($salesLogs->isNotEmpty())
                    <tr style="font-weight: bold; background-color: #f8fafc;">
                        <td colspan="6" class="text-right">Total Income / Cash Inflows:</td>
                        <td class="text-right income-text">{{ $fmt((float) $totalIncome) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endif

    @if ($reportType === 'all' || $reportType === 'expense')
        <!-- Operating Expense Log -->
        <div class="section-title">{{ $reportType === 'all' ? 'II. ' : '' }}Operating Expense Details (Cash Outflows)</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 11%;">Date</th>
                    <th style="width: 13%;">Trans #</th>
                    <th style="width: 15%;">Reference #</th>
                    <th style="width: 15%;">Category</th>
                    <th style="width: 10%;">Method</th>
                    <th style="width: 22%;">Description</th>
                    <th style="width: 14%;" class="text-right">Amount (PHP)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($expenseLogs as $tx)
                    <tr>
                        <td>{{ $tx->date->format('Y-m-d') }}</td>
                        <td class="ref-badge">#TXN-{{ str_pad($tx->id, 5, '0', STR_PAD_LEFT) }}</td>
                        <td class="ref-badge">{{ $tx->reference_number ?: 'N/A' }}</td>
                        <td>{{ $tx->category }}</td>
                        <td>{{ $tx->payment_method }}</td>
                        <td>{{ $tx->description ?: '-' }}</td>
                        <td class="text-right expense-text">{{ number_format($tx->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: #94a3b8; padding: 12px;">No expense records found for this period.</td>
                    </tr>
                @endforelse
                @if ($expenseLogs->isNotEmpty())
                    <tr style="font-weight: bold; background-color: #f8fafc;">
                        <td colspan="6" class="text-right">Total Operating Expenses:</td>
                        <td class="text-right expense-text">{{ $fmt((float) $totalExpense) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endif

    <div class="footer">
        Official Financial Summary generated by Two J’s AquaTrack Management System for Two J’s Water Station.
    </div>
</body>
</html>
