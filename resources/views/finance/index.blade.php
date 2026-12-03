<x-layouts.app title="Finance & Bookkeeping">
    <x-page-header title="Finance & Bookkeeping" subtitle="Station revenue logs, utility expenses, operational costs, and net margins">
        <div class="flex items-center gap-2 flex-wrap">
            <button
                type="button"
                x-data
                x-on:click="$dispatch('open-modal', 'export-pdf-modal')"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-sm transition cursor-pointer"
            >
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span>Generate PDF Report</span>
            </button>
            <a
                href="{{ route('credit-payments.index') }}"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-semibold text-sm transition"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span>Credit Repayments</span>
            </a>
            <button
                type="button"
                x-data
                x-on:click="$dispatch('open-modal', 'add-transaction-modal')"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm shadow-md shadow-blue-500/20 transition cursor-pointer"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span>Record Transaction</span>
            </button>
        </div>
    </x-page-header>

    <!-- All-Time Metric Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
        <x-stat-card
            title="Total Income (All-Time)"
            value="₱{{ number_format($totalIncome, 2) }}"
            subtext="Gross station revenue & water sales"
            iconBg="bg-emerald-50 text-emerald-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Total Expenses (All-Time)"
            value="₱{{ number_format($totalExpenses, 2) }}"
            subtext="Utilities, supplies, and maintenance"
            iconBg="bg-rose-50 text-rose-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 13l-5 5m0 0l-5-5m5 5V6" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Net Profit (All-Time)"
            value="{{ \App\Services\FinancialReportService::formatCurrency($netProfit) }}"
            subtext="{{ $netProfit >= 0 ? 'Profitable cumulative station balance' : 'Negative operating balance' }}"
            iconBg="{{ $netProfit >= 0 ? 'bg-blue-50 text-blue-600' : 'bg-rose-50 text-rose-600' }}"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- 30-Day Cash Flow & Receivables Snapshot -->
    @php
        $fmt = fn (float $val) => \App\Services\FinancialReportService::formatCurrency($val);
    @endphp
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 mb-8">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Cash Flow &amp; Receivables Overview (Past 30 Days)</h2>
                <p class="text-xs text-slate-500 mt-0.5">Actual collected cash movements (including Credit Collections) vs. unpaid receivables</p>
            </div>
            <div class="flex items-center gap-1.5 flex-wrap">
                <a href="{{ route('reports.index', ['period' => 'day']) }}#cash-flow" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">Daily Cash Flow</a>
                <a href="{{ route('reports.index', ['period' => 'week']) }}#cash-flow" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">Weekly</a>
                <a href="{{ route('reports.index', ['period' => 'month']) }}#cash-flow" class="px-3 py-1.5 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-semibold transition">Monthly &amp; Custom →</a>
            </div>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4 pt-4 text-xs">
            <div class="p-3 rounded-xl bg-emerald-50/60 border border-emerald-100">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-emerald-700">Cash Inflows (30d)</span>
                <span class="block text-base font-extrabold text-emerald-800 mt-0.5">{{ $fmt($cashFlowInflows) }}</span>
                <span class="block text-[10px] text-emerald-700 mt-0.5">Sales: {{ $fmt($collectedSalesTotal) }} | Coll: {{ $fmt($creditCollectionsTotal) }}</span>
            </div>
            <div class="p-3 rounded-xl bg-rose-50/60 border border-rose-100">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-rose-700">Cash Outflows (30d)</span>
                <span class="block text-base font-extrabold text-rose-800 mt-0.5">{{ $fmt($cashFlowOutflows) }}</span>
                <span class="block text-[10px] text-rose-700 mt-0.5">Operating disbursements</span>
            </div>
            <div class="p-3 rounded-xl bg-blue-50/60 border border-blue-100">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-blue-700">Net Cash Flow (30d)</span>
                <span class="block text-base font-extrabold mt-0.5 {{ $cashFlowNet >= 0 ? 'text-blue-800' : 'text-rose-700' }}">{{ $fmt($cashFlowNet) }}</span>
                <span class="block text-[10px] text-slate-500 mt-0.5">Inflows minus outflows</span>
            </div>
            <div class="p-3 rounded-xl bg-amber-50/60 border border-amber-100">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-amber-700">Outstanding Credit</span>
                <span class="block text-base font-extrabold text-amber-800 mt-0.5">{{ $fmt($outstandingCreditTotal) }}</span>
                <span class="block text-[10px] text-amber-700 mt-0.5">{{ $outstandingCreditCount }} customer(s) (non-cash)</span>
            </div>
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/70">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-600">Unpaid Active Orders</span>
                <span class="block text-base font-extrabold text-slate-800 mt-0.5">{{ $fmt($unpaidOrdersTotal) }}</span>
                <span class="block text-[10px] text-slate-500 mt-0.5">{{ $unpaidOrdersCount }} unpaid order(s) (non-cash)</span>
            </div>
        </div>
    </div>

    <!-- Charts Section: 6 Months Bar Chart & Expense Donut Chart -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
        <!-- 6-Month Income vs Expense Bar Chart (2 cols) -->
        <div class="lg:col-span-2">
            <x-card title="Income vs Expense (Past 6 Months)" subtitle="Monthly aggregate comparison in Philippine Peso (₱)">
                <div class="h-64 sm:h-72 w-full">
                    <canvas id="sixMonthFinanceChart"></canvas>
                </div>
            </x-card>
        </div>

        <!-- Expense Breakdown Donut Chart (1 col) -->
        <div>
            <x-card title="Expense Breakdown" subtitle="Distribution by category">
                <div class="h-64 sm:h-72 w-full flex items-center justify-center">
                    <canvas id="expenseDonutChart"></canvas>
                </div>
            </x-card>
        </div>
    </div>

    <!-- Transactions Log Table -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 mb-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-1.5">
                <a
                    href="{{ route('finance.index', ['type' => '', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ empty($typeFilter) ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    All Transactions
                </a>
                <a
                    href="{{ route('finance.index', ['type' => 'income', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $typeFilter === 'income' ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Income Only
                </a>
                <a
                    href="{{ route('finance.index', ['type' => 'expense', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $typeFilter === 'expense' ? 'bg-rose-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Expenses Only
                </a>
            </div>

            <form method="GET" action="{{ route('finance.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="type" value="{{ $typeFilter }}">
                <div class="relative w-full sm:w-64">
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search category, note, or ref..."
                        class="w-full pl-9 pr-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 focus:outline-hidden focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    >
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
            </form>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        @if ($transactions->isEmpty())
            <x-empty-state message="No transactions yet." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-4 sm:px-6">Date</th>
                            <th class="py-3.5 px-4">Type</th>
                            <th class="py-3.5 px-4">Category</th>
                            <th class="py-3.5 px-4">Ref #</th>
                            <th class="py-3.5 px-4">Description</th>
                            <th class="py-3.5 px-4">Payment Method</th>
                            <th class="py-3.5 px-4 text-right">Amount</th>
                            <th class="py-3.5 px-4 sm:px-6 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach ($transactions as $tx)
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="py-3.5 px-4 sm:px-6 font-medium text-slate-600 whitespace-nowrap">
                                    {{ $tx->date->format('M d, Y') }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <x-status-badge :status="ucfirst($tx->type)" />
                                </td>
                                <td class="py-3.5 px-4 font-bold text-slate-800">
                                    {{ $tx->category }}
                                </td>
                                <td class="py-3.5 px-4 font-mono whitespace-nowrap">
                                    @if ($tx->reference_number)
                                        <span class="inline-flex px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 font-semibold text-[11px]">
                                            {{ $tx->reference_number }}
                                        </span>
                                    @else
                                        <span class="text-slate-400 font-normal">N/A</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-slate-600 max-w-xs truncate" title="{{ $tx->description }}">
                                    {{ $tx->description ?: '-' }}
                                    @if ($tx->order_id)
                                        <span class="text-[10px] text-blue-600 ml-1 font-semibold">(Order #{{ $tx->order_id }})</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-slate-500">
                                    {{ $tx->payment_method }}
                                </td>
                                <td class="py-3.5 px-4 text-right font-bold whitespace-nowrap {{ $tx->type === 'income' ? 'text-emerald-600' : 'text-rose-600' }}">
                                    {{ $tx->type === 'income' ? '+' : '-' }}₱{{ number_format($tx->amount, 2) }}
                                </td>
                                <td class="py-3.5 px-4 sm:px-6 text-center">
                                    <button
                                        type="button"
                                        x-on:click="$dispatch('open-modal', 'view-transaction-{{ $tx->id }}')"
                                        class="px-2.5 py-1 rounded-lg text-blue-600 hover:text-blue-800 hover:bg-blue-50 font-semibold text-xs transition cursor-pointer"
                                    >
                                        Details
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100">
                {{ $transactions->links() }}
            </div>
        @endif
    </div>

    <!-- Modals for Transaction Details -->
    @foreach ($transactions as $tx)
        <x-modal name="view-transaction-{{ $tx->id }}" title="Transaction Details — #TXN-{{ str_pad($tx->id, 5, '0', STR_PAD_LEFT) }}" maxWidth="max-w-md">
            <div class="space-y-4 text-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div>
                        <span class="text-slate-400 uppercase text-[10px] font-bold block">Transaction ID</span>
                        <span class="font-mono font-bold text-slate-800 text-sm">#TXN-{{ str_pad($tx->id, 5, '0', STR_PAD_LEFT) }}</span>
                    </div>
                    <div>
                        <x-status-badge :status="ucfirst($tx->type)" />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <span class="text-slate-400 uppercase text-[10px] font-bold block">Date</span>
                        <span class="font-semibold text-slate-800">{{ $tx->date->format('F d, Y') }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 uppercase text-[10px] font-bold block">Category</span>
                        <span class="font-semibold text-slate-800">{{ $tx->category }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 uppercase text-[10px] font-bold block">Payment Method</span>
                        <span class="font-semibold text-slate-800">{{ $tx->payment_method }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 uppercase text-[10px] font-bold block">Amount</span>
                        <span class="font-black text-sm {{ $tx->type === 'income' ? 'text-emerald-600' : 'text-rose-600' }}">
                            ₱{{ number_format($tx->amount, 2) }}
                        </span>
                    </div>
                </div>

                <div class="p-3 bg-slate-50 rounded-xl space-y-1">
                    <span class="text-slate-400 uppercase text-[10px] font-bold block">External Receipt / Reference #</span>
                    <div class="font-mono font-bold text-slate-800 text-xs">
                        @if ($tx->reference_number)
                            <span class="text-blue-700 bg-blue-50 px-2 py-0.5 rounded border border-blue-200/60 inline-block">
                                {{ $tx->reference_number }}
                            </span>
                        @else
                            <span class="text-slate-400 font-normal">N/A (No external reference recorded)</span>
                        @endif
                    </div>
                </div>

                <div>
                    <span class="text-slate-400 uppercase text-[10px] font-bold block mb-1">Description / Notes</span>
                    <p class="text-slate-700 bg-white p-3 rounded-xl border border-slate-100 leading-relaxed">
                        {{ $tx->description ?: 'No description provided.' }}
                    </p>
                </div>

                @if ($tx->order_id)
                    <div class="p-2.5 rounded-xl bg-blue-50/70 border border-blue-100 text-[11px] text-blue-800 flex items-center justify-between">
                        <span>Associated Delivery Order:</span>
                        <span class="font-bold font-mono">Order #{{ $tx->order_id }}</span>
                    </div>
                @endif

                @if ($tx->creditPayment)
                    <div class="p-2.5 rounded-xl bg-emerald-50/70 border border-emerald-100 text-[11px] text-emerald-800 flex items-center justify-between">
                        <span>Associated Credit Repayment:</span>
                        <span class="font-bold font-mono">{{ $tx->creditPayment->payment_number }}</span>
                    </div>
                @endif

                <div class="pt-3 border-t border-slate-100 flex justify-end">
                    <button
                        type="button"
                        x-on:click="$dispatch('close-modal', 'view-transaction-{{ $tx->id }}')"
                        class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs"
                    >
                        Close
                    </button>
                </div>
            </div>
        </x-modal>
    @endforeach

    <!-- Record Transaction Modal -->
    <x-modal name="add-transaction-modal" title="Record Manual Transaction" maxWidth="max-w-md">
        <form method="POST" action="{{ route('finance.store') }}" class="space-y-4">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Type *</label>
                    <select name="type" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                        <option value="expense" selected>Expense</option>
                        <option value="income">Income</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Date *</label>
                    <input type="date" name="date" value="{{ now()->toDateString() }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Category *</label>
                <select name="category" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                    <option value="Electricity">Electricity (Power Bill)</option>
                    <option value="Water Bill">Water Bill (Water Utility)</option>
                    <option value="Payroll">Payroll (Salaries &amp; Wages)</option>
                    <option value="Rider Wages">Rider Wages &amp; Payroll</option>
                    <option value="Supplies">Station Supplies (Caps, Seals, Jugs)</option>
                    <option value="Maintenance">Maintenance & Repairs</option>
                    <option value="Water Sales">Water Sales (Manual)</option>
                    <option value="Debt Collection">Debt Collection / Credit Repayment</option>
                    <option value="Other">Other Expense / Income</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Amount (₱) *</label>
                    <input type="number" step="0.01" name="amount" min="0.01" required placeholder="0.00" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 font-bold">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Method *</label>
                    <select name="payment_method" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                        <option value="Cash" selected>Cash</option>
                        <option value="GCash">GCash</option>
                        <option value="Maya">Maya</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                    Reference / Receipt # (Optional)
                </label>
                <input
                    type="text"
                    name="reference_number"
                    maxlength="100"
                    placeholder="e.g. Meralco OR #12345, Manila Water Ref, Check #"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800"
                >
                <p class="text-[11px] text-slate-400 mt-1">External bill, invoice, or official receipt reference number.</p>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Description</label>
                <textarea name="description" rows="2" placeholder="Invoice details, payee, or notes..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800"></textarea>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" @click="$dispatch('close-modal', 'add-transaction-modal')" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Save Transaction</button>
            </div>
        </form>
    </x-modal>

    <!-- Generate Financial PDF Report Modal -->
    <x-modal name="export-pdf-modal" title="Generate Financial PDF Report" maxWidth="max-w-md">
        <form method="GET" action="{{ route('reports.pdf') }}" x-data="{
            startDate: '{{ now()->startOfMonth()->toDateString() }}',
            endDate: '{{ now()->toDateString() }}',
            get isInvalidRange() {
                return this.startDate && this.endDate && this.endDate < this.startDate;
            }
        }" class="space-y-4">
            <input type="hidden" name="period" value="custom">

            <p class="text-xs text-slate-600">
                Generate an official BIR-style financial PDF summary statement covering all income, expenses, and reference numbers for your selected date range.
            </p>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Report Filter *</label>
                <select
                    name="type"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-800 focus:outline-hidden focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                >
                    <option value="all" selected>All Transactions (Income &amp; Expenses)</option>
                    <option value="income">Income Only</option>
                    <option value="expense">Expenses Only</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Start Date *</label>
                    <input
                        type="date"
                        name="start_date"
                        x-model="startDate"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 focus:outline-hidden focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    >
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">End Date *</label>
                    <input
                        type="date"
                        name="end_date"
                        x-model="endDate"
                        :min="startDate"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 focus:outline-hidden focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    >
                </div>
            </div>

            <div x-show="isInvalidRange" x-cloak class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
                End Date cannot be earlier than Start Date.
            </div>

            <div class="pt-3 border-t border-slate-100 flex items-center justify-between">
                <a
                    href="{{ route('reports.index') }}"
                    class="text-xs text-blue-600 hover:text-blue-800 font-semibold"
                >
                    Go to Full Reports →
                </a>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        x-on:click="$dispatch('close-modal', 'export-pdf-modal')"
                        class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="isInvalidRange"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold disabled:opacity-50 disabled:cursor-not-allowed shadow-xs transition"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Generate PDF</span>
                    </button>
                </div>
            </div>
        </form>
    </x-modal>

    <!-- Chart.js Setup -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // 1. 6-Month Income vs Expense
            const ctx1 = document.getElementById('sixMonthFinanceChart');
            if (ctx1 && window.Chart) {
                new window.Chart(ctx1, {
                    type: 'bar',
                    data: {
                        labels: {!! json_encode($sixMonthLabels) !!},
                        datasets: [
                            {
                                label: 'Income',
                                data: {!! json_encode($sixMonthIncome) !!},
                                backgroundColor: 'rgba(37, 99, 235, 0.85)',
                                borderRadius: 8,
                            },
                            {
                                label: 'Expense',
                                data: {!! json_encode($sixMonthExpenses) !!},
                                backgroundColor: 'rgba(244, 63, 94, 0.75)',
                                borderRadius: 8,
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'top', labels: { boxWidth: 12 } },
                            tooltip: {
                                callbacks: {
                                    label: function (ctx) {
                                        return ctx.dataset.label + ': ₱' + Number(ctx.raw).toLocaleString('en-PH', { minimumFractionDigits: 2 });
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { callback: function (v) { return '₱' + v; } }
                            }
                        }
                    }
                });
            }

            // 2. Expense Breakdown Donut Chart
            const ctx2 = document.getElementById('expenseDonutChart');
            if (ctx2 && window.Chart) {
                const rawCategories = {!! json_encode($expenseCategories) !!};
                const labels = Object.keys(rawCategories);
                const values = Object.values(rawCategories);

                new window.Chart(ctx2, {
                    type: 'doughnut',
                    data: {
                        labels: labels.length ? labels : ['No Expenses'],
                        datasets: [{
                            data: values.length ? values : [1],
                            backgroundColor: [
                                '#f43f5e', '#fbbf24', '#0284c7', '#10b981', '#8b5cf6', '#64748b'
                            ],
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } },
                            tooltip: {
                                callbacks: {
                                    label: function (ctx) {
                                        return ctx.label + ': ₱' + Number(ctx.raw).toLocaleString('en-PH', { minimumFractionDigits: 2 });
                                    }
                                }
                            }
                        },
                        cutout: '65%'
                    }
                });
            }
        });
    </script>
</x-layouts.app>
