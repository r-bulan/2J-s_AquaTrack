<x-layouts.app title="Financial Reports">
    @php
        $fmt = fn (float $val) => \App\Services\FinancialReportService::formatCurrency($val);
        $exportParams = array_filter([
            'period' => $period,
            'type' => $reportType,
            'start_date' => $period === 'custom' ? $startDate : null,
            'end_date' => $period === 'custom' ? $endDate : null,
        ]);
        $csvParams = array_filter([
            'period' => $period,
            'start_date' => $period === 'custom' ? $startDate : null,
            'end_date' => $period === 'custom' ? $endDate : null,
        ]);
    @endphp

    <x-page-header title="Financial Reports & Cash Flow" subtitle="Cash inflows, outflows, credit collections, and filterable BIR-style financial statements">
        <div class="flex items-center gap-2 flex-wrap">
            <a
                href="{{ route('reports.pdf', $exportParams) }}"
                class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-md shadow-blue-500/20 transition"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span>Export PDF ({{ $reportTypeLabel }})</span>
            </a>

            <a
                href="{{ route('reports.sales-csv', $csvParams) }}"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Sales CSV</span>
            </a>

            <a
                href="{{ route('reports.expense-csv', $csvParams) }}"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Expense CSV</span>
            </a>
        </div>
    </x-page-header>

    <!-- Period, Report Type & Custom Date Range Filter -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-5 mb-6 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <!-- Preset Period Buttons -->
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Presets:</span>
                <a
                    href="{{ route('reports.index', ['period' => 'day', 'type' => $reportType]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $period === 'day' ? 'bg-blue-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Today (Daily)
                </a>
                <a
                    href="{{ route('reports.index', ['period' => 'week', 'type' => $reportType]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $period === 'week' ? 'bg-blue-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    This Week (7 Days)
                </a>
                <a
                    href="{{ route('reports.index', ['period' => 'month', 'type' => $reportType]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $period === 'month' ? 'bg-blue-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    This Month (30 Days)
                </a>
                <a
                    href="{{ route('reports.index', ['period' => 'year', 'type' => $reportType]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $period === 'year' ? 'bg-blue-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    This Year (365 Days)
                </a>
            </div>

            <!-- Active Scope Indicator -->
            <div class="text-xs text-slate-500 font-medium bg-slate-50 px-3.5 py-1.5 rounded-xl border border-slate-100 shrink-0">
                Current Scope: <strong class="text-slate-800">{{ \Carbon\Carbon::parse($startDate)->format('M d, Y') }}</strong> to <strong class="text-slate-800">{{ \Carbon\Carbon::parse($endDate)->format('M d, Y') }}</strong>
                <span class="mx-1.5 text-slate-300">|</span>
                <strong class="text-blue-700">{{ $reportTypeLabel }}</strong>
            </div>
        </div>

        <!-- Custom Date Range & Report Filter Form -->
        <div class="pt-4 border-t border-slate-100">
            <form
                method="GET"
                action="{{ route('reports.index') }}"
                x-data="{
                    startDate: '{{ $startDate }}',
                    endDate: '{{ $endDate }}',
                    reportType: '{{ $reportType }}',
                    get isInvalidRange() {
                        return this.startDate && this.endDate && this.endDate < this.startDate;
                    }
                }"
                class="space-y-3"
            >
                <input type="hidden" name="period" value="custom">

                <div class="flex flex-col sm:flex-row sm:items-end gap-3 flex-wrap">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Start Date *</label>
                        <input
                            type="date"
                            name="start_date"
                            x-model="startDate"
                            required
                            class="w-full sm:w-auto px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 focus:outline-hidden focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                        >
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">End Date *</label>
                        <input
                            type="date"
                            name="end_date"
                            x-model="endDate"
                            :min="startDate"
                            required
                            class="w-full sm:w-auto px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 focus:outline-hidden focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                        >
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Report Filter *</label>
                        <select
                            name="type"
                            x-model="reportType"
                            class="w-full sm:w-auto px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-800 focus:outline-hidden focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                        >
                            <option value="all">All Transactions</option>
                            <option value="income">Income Only</option>
                            <option value="expense">Expenses Only</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2 pt-1 sm:pt-0">
                        <button
                            type="submit"
                            formaction="{{ route('reports.index') }}"
                            :disabled="isInvalidRange"
                            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-semibold text-xs shadow-xs disabled:opacity-50 disabled:cursor-not-allowed transition cursor-pointer"
                        >
                            Filter View
                        </button>
                        <button
                            type="submit"
                            formaction="{{ route('reports.pdf') }}"
                            :disabled="isInvalidRange"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-xs disabled:opacity-50 disabled:cursor-not-allowed transition cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>Generate PDF</span>
                        </button>
                    </div>
                </div>

                <p x-show="isInvalidRange" x-cloak class="text-xs font-semibold text-rose-600">
                    End Date cannot be earlier than Start Date.
                </p>

                @if ($errors->has('start_date') || $errors->has('end_date') || $errors->has('type'))
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs">
                        {{ $errors->first('start_date') ?: ($errors->first('end_date') ?: $errors->first('type')) }}
                    </div>
                @endif
            </form>
        </div>
    </div>

    <!-- Cash Flow Section -->
    <div id="cash-flow" class="space-y-6 mb-8">
        <!-- 3 Primary Cash Flow KPI Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
            <x-stat-card
                title="Total Cash Inflows"
                value="{{ $fmt($totalCashInflows) }}"
                subtext="Sales {{ $fmt($collectedSalesTotal) }} + Collections {{ $fmt($creditCollectionsTotal) }}"
                iconBg="bg-emerald-50 text-emerald-600"
            >
                <x-slot:icon>
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12" />
                    </svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card
                title="Total Cash Outflows"
                value="{{ $fmt($totalCashOutflows) }}"
                subtext="{{ count($cashOutflowLogs) }} expense disbursement(s)"
                iconBg="bg-rose-50 text-rose-600"
            >
                <x-slot:icon>
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 13l-5 5m0 0l-5-5m5 5V6" />
                    </svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card
                title="Net Cash Flow"
                value="{{ $fmt($netCashFlow) }}"
                subtext="{{ $periodLabel }}"
                iconBg="{{ $netCashFlow >= 0 ? 'bg-blue-50 text-blue-600' : 'bg-rose-50 text-rose-600' }}"
            >
                <x-slot:icon>
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </x-slot:icon>
            </x-stat-card>
        </div>

        <!-- Cash Flow Composition & Uncollected Distinction -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Left: Cash Flow & Payment Channel Breakdown -->
            <x-card title="Cash Flow Breakdown" subtitle="Actual money received and disbursed (cash-collected basis)">
                <div class="space-y-3 text-xs">
                    <div class="flex items-center justify-between py-1.5 border-b border-slate-100">
                        <span class="text-slate-600">Collected Water Sales &amp; Other Inflows</span>
                        <span class="font-bold text-slate-900">{{ $fmt($collectedSalesTotal) }}</span>
                    </div>
                    <div class="flex items-center justify-between py-1.5 border-b border-slate-100">
                        <div>
                            <span class="text-slate-600">Credit Debt Collections</span>
                            <span class="ml-1.5 inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-semibold text-[10px]">
                                {{ $creditCollectionsCount }} payment(s)
                            </span>
                        </div>
                        <span class="font-bold text-emerald-600">{{ $fmt($creditCollectionsTotal) }}</span>
                    </div>
                    <div class="flex items-center justify-between py-1.5 border-b border-slate-100 bg-emerald-50/40 px-2.5 rounded-lg">
                        <span class="font-bold text-emerald-900">Total Cash Inflows</span>
                        <span class="font-extrabold text-emerald-700">{{ $fmt($totalCashInflows) }}</span>
                    </div>
                    <div class="flex items-center justify-between py-1.5 border-b border-slate-100 bg-rose-50/40 px-2.5 rounded-lg">
                        <span class="font-bold text-rose-900">Total Cash Outflows (Expenses)</span>
                        <span class="font-extrabold text-rose-700">-{{ $fmt($totalCashOutflows) }}</span>
                    </div>
                    <div class="flex items-center justify-between pt-2 px-2.5">
                        <span class="font-extrabold text-slate-900 text-sm">Net Cash Flow</span>
                        <span class="font-black text-base {{ $netCashFlow >= 0 ? 'text-blue-700' : 'text-rose-600' }}">
                            {{ $fmt($netCashFlow) }}
                        </span>
                    </div>

                    <!-- Payment Channel Breakdown -->
                    <div class="pt-3 mt-2 border-t border-slate-100">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Net Movement by Payment Method</p>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            @foreach ($paymentChannels as $method => $channel)
                                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100">
                                    <span class="block text-[10px] font-bold text-slate-500 uppercase">{{ $method }}</span>
                                    <span class="block text-xs font-extrabold mt-0.5 {{ $channel['net'] >= 0 ? 'text-slate-800' : 'text-rose-600' }}">
                                        {{ $fmt($channel['net']) }}
                                    </span>
                                    <span class="block text-[10px] text-slate-400 mt-0.5">In: {{ $fmt($channel['inflow']) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </x-card>

            <!-- Right: Uncollected Balances & Receivables Distinction -->
            <x-card title="Receivables & Uncollected Balances" subtitle="Excluded from Cash Inflows until actual payment is collected">
                <div class="space-y-3 text-xs">
                    <div class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200/70 flex items-center justify-between gap-3">
                        <div>
                            <p class="font-bold text-amber-900">Outstanding Credit Balance (Utang)</p>
                            <p class="text-[11px] text-amber-700 mt-0.5">
                                {{ $outstandingCreditCount }} customer(s) with unpaid credit ledger balances
                            </p>
                        </div>
                        <span class="text-sm font-black text-amber-800 whitespace-nowrap">{{ $fmt($outstandingCreditTotal) }}</span>
                    </div>

                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-3">
                        <div>
                            <p class="font-bold text-slate-800">Unpaid Active Orders</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                {{ $unpaidOrdersCount }} pending/active order(s) not yet paid or settled
                            </p>
                        </div>
                        <span class="text-sm font-black text-slate-700 whitespace-nowrap">{{ $fmt($unpaidOrdersTotal) }}</span>
                    </div>

                    <div class="p-3.5 rounded-xl bg-blue-50/60 border border-blue-100 flex items-center justify-between gap-3">
                        <div>
                            <p class="font-bold text-blue-900">Credit-Term Sales Billed in Period (Non-Cash)</p>
                            <p class="text-[11px] text-blue-700 mt-0.5">
                                {{ $creditSalesCount }} delivered credit order(s) — enters Cash Inflow only upon repayment
                            </p>
                        </div>
                        <span class="text-sm font-black text-blue-800 whitespace-nowrap">{{ $fmt($creditSalesTotal) }}</span>
                    </div>

                    <p class="text-[11px] text-slate-500 leading-relaxed pt-1">
                        <strong>Accounting Rule:</strong> Credit repayments collected during this period ({{ $fmt($creditCollectionsTotal) }}) are included in Cash Inflows under <em>Debt Collection</em> and are never double-counted as new water sales.
                    </p>
                </div>
            </x-card>
        </div>

        <!-- Daily Cash Flow Breakdown Table -->
        <x-card title="Cash Flow Breakdown by Date" subtitle="Daily collected inflows, disbursements, and net cash position">
            @if (empty($dailyCashFlow))
                <x-empty-state message="No cash flow movements recorded in this period." />
            @else
                <div class="overflow-x-auto max-h-80">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-100 text-slate-400 font-semibold uppercase text-[10px]">
                                <th class="py-2.5 px-3">Date</th>
                                <th class="py-2.5 px-3 text-right">Collected Sales</th>
                                <th class="py-2.5 px-3 text-right">Credit Collections</th>
                                <th class="py-2.5 px-3 text-right">Total Inflow</th>
                                <th class="py-2.5 px-3 text-right">Cash Outflow</th>
                                <th class="py-2.5 px-3 text-right">Net Cash Flow</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($dailyCashFlow as $day)
                                <tr class="hover:bg-slate-50/50">
                                    <td class="py-2.5 px-3 font-medium text-slate-700 whitespace-nowrap">
                                        {{ \Carbon\Carbon::parse($day['date'])->format('M d, Y') }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right text-slate-600 whitespace-nowrap">
                                        {{ $fmt($day['collected_sales']) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right text-emerald-600 font-medium whitespace-nowrap">
                                        {{ $fmt($day['credit_collections']) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-bold text-emerald-700 whitespace-nowrap">
                                        {{ $fmt($day['inflow']) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-bold text-rose-600 whitespace-nowrap">
                                        {{ $fmt($day['outflow']) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-extrabold whitespace-nowrap {{ $day['net'] >= 0 ? 'text-blue-700' : 'text-rose-600' }}">
                                        {{ $fmt($day['net']) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>

    <!-- Transaction Detail Tables (Respects Selected Report Filter: all, income, expense) -->
    <div class="grid grid-cols-1 {{ $reportType === 'all' ? 'lg:grid-cols-2' : '' }} gap-6">
        @if ($reportType === 'all' || $reportType === 'income')
            <!-- Sales & Collections Log Table -->
            <x-card title="Income & Collections Log" subtitle="Actual collected water sales and debt collections for selected period">
                @if ($salesLogs->isEmpty())
                    <x-empty-state message="No sales records in this period." />
                @else
                    <div class="overflow-x-auto max-h-96">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-slate-100 text-slate-400 font-semibold uppercase text-[10px]">
                                    <th class="py-2.5 px-3">Date</th>
                                    <th class="py-2.5 px-3">Ref #</th>
                                    <th class="py-2.5 px-3">Category</th>
                                    <th class="py-2.5 px-3">Description</th>
                                    <th class="py-2.5 px-3 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($salesLogs as $s)
                                    <tr class="hover:bg-slate-50/50">
                                        <td class="py-2.5 px-3 text-slate-500 whitespace-nowrap">{{ $s->date->format('M d, Y') }}</td>
                                        <td class="py-2.5 px-3 font-mono text-slate-600 whitespace-nowrap">
                                            @if ($s->reference_number)
                                                <span class="inline-flex px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-medium text-[10px]">{{ $s->reference_number }}</span>
                                            @else
                                                <span class="text-slate-400">N/A</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-3 font-semibold text-slate-700 whitespace-nowrap">
                                            {{ $s->category }}
                                            <span class="block text-[10px] font-normal text-slate-400">{{ $s->payment_method }}</span>
                                        </td>
                                        <td class="py-2.5 px-3 text-slate-600 truncate max-w-xs" title="{{ $s->description }}">{{ $s->description }}</td>
                                        <td class="py-2.5 px-3 text-right font-bold text-emerald-600 whitespace-nowrap">{{ $fmt((float) $s->amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        @endif

        @if ($reportType === 'all' || $reportType === 'expense')
            <!-- Expense Log Table -->
            <x-card title="Expense Log" subtitle="Operating and maintenance expenditures for selected period">
                @if ($expenseLogs->isEmpty())
                    <x-empty-state message="No expenses recorded in this period." />
                @else
                    <div class="overflow-x-auto max-h-96">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-slate-100 text-slate-400 font-semibold uppercase text-[10px]">
                                    <th class="py-2.5 px-3">Date</th>
                                    <th class="py-2.5 px-3">Ref #</th>
                                    <th class="py-2.5 px-3">Category</th>
                                    <th class="py-2.5 px-3">Description</th>
                                    <th class="py-2.5 px-3 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($expenseLogs as $e)
                                    <tr class="hover:bg-slate-50/50">
                                        <td class="py-2.5 px-3 text-slate-500 whitespace-nowrap">{{ $e->date->format('M d, Y') }}</td>
                                        <td class="py-2.5 px-3 font-mono text-slate-600 whitespace-nowrap">
                                            @if ($e->reference_number)
                                                <span class="inline-flex px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-medium text-[10px]">{{ $e->reference_number }}</span>
                                            @else
                                                <span class="text-slate-400">N/A</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-3 font-semibold text-slate-700 whitespace-nowrap">
                                            {{ $e->category }}
                                            <span class="block text-[10px] font-normal text-slate-400">{{ $e->payment_method }}</span>
                                        </td>
                                        <td class="py-2.5 px-3 text-slate-600 truncate max-w-xs" title="{{ $e->description }}">{{ $e->description }}</td>
                                        <td class="py-2.5 px-3 text-right font-bold text-rose-600 whitespace-nowrap">{{ $fmt((float) $e->amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        @endif
    </div>
</x-layouts.app>
