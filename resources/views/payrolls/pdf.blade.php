@php
    $fmt = fn (float $val): string => 'PHP ' . number_format($val, 2);
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Two J’s Water Station - Payroll {{ $payroll->payroll_number }}</title>
    <style>
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            color: #1e293b;
            font-size: 11px;
            line-height: 1.45;
            margin: 0;
            padding: 24px;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #2563eb;
            padding-bottom: 12px;
            margin-bottom: 18px;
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
            font-size: 12px;
            color: #2563eb;
            font-weight: normal;
        }
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .badge-paid {
            background-color: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }
        .badge-unpaid {
            background-color: #fef3c7;
            color: #92400e;
            border: 1px solid #fcd34d;
        }
        .meta-table, .breakdown-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .meta-table td {
            padding: 4px 6px;
            vertical-align: top;
        }
        .breakdown-table th {
            background-color: #f1f5f9;
            color: #334155;
            text-align: left;
            padding: 8px 10px;
            border-bottom: 1px solid #cbd5e1;
            font-size: 10px;
            text-transform: uppercase;
        }
        .breakdown-table td {
            padding: 8px 10px;
            border-bottom: 1px solid #e2e8f0;
        }
        .text-right {
            text-align: right;
        }
        .total-row td {
            background-color: #eff6ff;
            font-weight: bold;
            font-size: 12px;
            color: #1d4ed8;
            border-top: 2px solid #93c5fd;
            border-bottom: 2px solid #93c5fd;
        }
        .note-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            padding: 10px;
            margin-bottom: 18px;
            font-size: 10px;
            color: #475569;
        }
        .signatures {
            width: 100%;
            margin-top: 32px;
        }
        .signatures td {
            width: 45%;
            text-align: center;
            padding-top: 24px;
        }
        .sig-line {
            border-top: 1px solid #64748b;
            padding-top: 4px;
            font-size: 10px;
            color: #475569;
        }
        .footer {
            margin-top: 24px;
            border-top: 1px solid #e2e8f0;
            padding-top: 8px;
            font-size: 9px;
            color: #94a3b8;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Two J’s Water Station</h1>
        <h2>Employee Payroll &amp; Compensation Voucher — {{ $payroll->payroll_number }}</h2>
    </div>

    <table class="meta-table">
        <tr>
            <td style="width: 55%;">
                <strong>Employee / Rider:</strong> {{ $payroll->employee_name }}<br>
                <strong>Role:</strong> {{ $payroll->employee_role }}<br>
                @if ($payroll->employee_contact)
                    <strong>Contact:</strong> {{ $payroll->employee_contact }}<br>
                @endif
                @if ($payroll->wage_rate_snapshot !== null)
                    <strong>Recorded Daily Rate:</strong> {{ $fmt((float) $payroll->wage_rate_snapshot) }}<br>
                @endif
            </td>
            <td style="width: 45%; text-align: right;">
                <span class="badge {{ $payroll->isPaid() ? 'badge-paid' : 'badge-unpaid' }}">
                    {{ $payroll->status }}
                </span><br><br>
                <strong>Salary Period:</strong> {{ $payroll->formatted_period }}<br>
                <strong>Dates:</strong> {{ $payroll->period_start->format('M d, Y') }} to {{ $payroll->period_end->format('M d, Y') }}<br>
                <strong>Date Generated:</strong> {{ $generatedAt }}
            </td>
        </tr>
    </table>

    <table class="breakdown-table">
        <thead>
            <tr>
                <th>Compensation / Deduction Item</th>
                <th>Details</th>
                <th class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><strong>Basic Salary</strong></td>
                <td>Base compensation for salary period</td>
                <td class="text-right">{{ $fmt((float) $payroll->basic_salary) }}</td>
            </tr>
            <tr>
                <td><strong>Additional Compensation</strong></td>
                <td>{{ $payroll->additional_compensation_notes ?: 'Bonuses, overtime, or allowances' }}</td>
                <td class="text-right">{{ $fmt((float) $payroll->additional_compensation) }}</td>
            </tr>
            <tr>
                <td><strong>Gross Pay</strong></td>
                <td>Basic Salary + Additional Compensation</td>
                <td class="text-right"><strong>{{ $fmt((float) $payroll->gross_pay) }}</strong></td>
            </tr>
            <tr>
                <td><strong>Deductions</strong></td>
                <td>{{ $payroll->deduction_notes ?: 'Cash advance offsets or deductions' }}</td>
                <td class="text-right">-{{ $fmt((float) $payroll->deductions) }}</td>
            </tr>
            <tr class="total-row">
                <td colspan="2">NET PAYABLE AMOUNT</td>
                <td class="text-right">{{ $fmt((float) $payroll->net_pay) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="note-box">
        @if ($payroll->isPaid())
            <strong>Payment Information:</strong>
            Paid on {{ $payroll->payment_date?->format('M d, Y') }} via {{ $payroll->payment_method }}
            (Reference: {{ $payroll->reference_number ?: $payroll->payroll_number }})
            @if ($payroll->transaction_id)
                — Recorded as Finance Expense TXN-{{ str_pad((string) $payroll->transaction_id, 5, '0', STR_PAD_LEFT) }}.
            @endif
        @else
            <strong>Payment Status:</strong> Unpaid (Pending disbursement). Not recorded as a financial expense or cash outflow.
        @endif
        @if ($payroll->notes)
            <br><strong>Notes:</strong> {{ $payroll->notes }}
        @endif
    </div>

    <table class="signatures">
        <tr>
            <td>
                <div class="sig-line">Prepared / Approved By (Owner/Admin)</div>
            </td>
            <td style="width: 10%;"></td>
            <td>
                <div class="sig-line">Received By ({{ $payroll->employee_name }})</div>
            </td>
        </tr>
    </table>

    <div class="footer">
        Generated by Two J’s AquaTrack Payroll Management System • {{ $generatedAt }}
    </div>
</body>
</html>
