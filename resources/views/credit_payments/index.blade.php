<x-layouts.app title="Credit Debt Repayments">
    <x-page-header title="Credit Debt Repayments" subtitle="Audit trail and settlement history of customer debt collections">
        <div class="flex items-center gap-2 flex-wrap">
            <a
                href="{{ route('credit-payment-submissions.index') }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-semibold text-xs transition"
            >
                <span>Online Verifications</span>
                @if (($pendingSubmissionsCount ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-500 text-white">
                        {{ $pendingSubmissionsCount }}
                    </span>
                @endif
            </a>
            <a
                href="{{ route('customers.index') }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
                <span>Customers</span>
            </a>
            <a
                href="{{ route('finance.index') }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Finance</span>
            </a>
        </div>
    </x-page-header>

    <!-- Metrics Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-8">
        <x-stat-card
            title="Total Debt Collected (All-Time)"
            value="₱{{ number_format($totalCollected, 2) }}"
            subtext="Cumulative credit repayments received"
            iconBg="bg-emerald-50 text-emerald-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Today's Collections"
            value="₱{{ number_format($todayCollected, 2) }}"
            subtext="Collections received on {{ now()->format('M d, Y') }}"
            iconBg="bg-blue-50 text-blue-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 mb-6">
        <form method="GET" action="{{ route('credit-payments.index') }}" class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2 flex-1">
                <div class="relative w-full sm:w-64">
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search customer, payment #, note..."
                        class="w-full pl-9 pr-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 focus:outline-hidden focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    >
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>

                <select
                    name="method"
                    onchange="this.form.submit()"
                    class="px-3 py-2 rounded-xl border border-slate-200 text-xs text-slate-700 focus:outline-hidden focus:border-blue-500"
                >
                    <option value="">All Payment Methods</option>
                    <option value="Cash" {{ $method === 'Cash' ? 'selected' : '' }}>Cash</option>
                    <option value="GCash" {{ $method === 'GCash' ? 'selected' : '' }}>GCash</option>
                    <option value="Maya" {{ $method === 'Maya' ? 'selected' : '' }}>Maya</option>
                    <option value="Bank Transfer" {{ $method === 'Bank Transfer' ? 'selected' : '' }}>Bank Transfer</option>
                </select>

                <input
                    type="date"
                    name="date"
                    value="{{ $date }}"
                    onchange="this.form.submit()"
                    class="px-3 py-2 rounded-xl border border-slate-200 text-xs text-slate-700 focus:outline-hidden focus:border-blue-500"
                >

                @if ($search || $method || $date)
                    <a
                        href="{{ route('credit-payments.index') }}"
                        class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold transition"
                    >
                        Reset
                    </a>
                @endif
            </div>

            <div class="text-xs text-slate-500 font-medium self-end sm:self-center">
                Total: <strong>{{ $payments->total() }}</strong> records
            </div>
        </form>
    </div>

    <!-- Payments Table -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        @if ($payments->isEmpty())
            <x-empty-state message="No credit debt repayments recorded yet." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-4 sm:px-6">Date</th>
                            <th class="py-3.5 px-4">Payment #</th>
                            <th class="py-3.5 px-4">Customer</th>
                            <th class="py-3.5 px-4">Method</th>
                            <th class="py-3.5 px-4 sm:px-6 text-right">Amount Paid</th>
                            <th class="py-3.5 px-4 text-right">Prev Balance</th>
                            <th class="py-3.5 px-4 text-right">Remaining</th>
                            <th class="py-3.5 px-4">Recorded By</th>
                            <th class="py-3.5 px-4">Notes / Ref</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach ($payments as $payment)
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="py-3.5 px-4 sm:px-6 font-medium text-slate-600 whitespace-nowrap">
                                    {{ $payment->payment_date->format('M d, Y') }}
                                </td>
                                <td class="py-3.5 px-4 font-mono font-bold text-blue-700 text-[11px]">
                                    {{ $payment->payment_number }}
                                </td>
                                <td class="py-3.5 px-4">
                                    @if ($payment->customer)
                                        <a href="{{ route('customers.index', ['search' => $payment->customer->name]) }}" class="font-bold text-slate-800 hover:text-blue-600 transition">
                                            {{ $payment->customer->name }}
                                        </a>
                                        <span class="block text-[10px] text-slate-400">{{ $payment->customer->phone }}</span>
                                    @else
                                        <span class="text-slate-400">Unknown Customer</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold {{ $payment->payment_method === 'Cash' ? 'bg-emerald-50 text-emerald-700 border border-emerald-100' : 'bg-blue-50 text-blue-700 border border-blue-100' }}">
                                        {{ $payment->payment_method }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 sm:px-6 text-right font-extrabold text-emerald-600 whitespace-nowrap">
                                    +₱{{ number_format($payment->amount, 2) }}
                                </td>
                                <td class="py-3.5 px-4 text-right text-slate-500 whitespace-nowrap">
                                    ₱{{ number_format($payment->previous_balance, 2) }}
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap font-bold {{ $payment->remaining_balance <= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                    ₱{{ number_format($payment->remaining_balance, 2) }}
                                    @if ($payment->remaining_balance <= 0)
                                        <span class="ml-1 text-[9px] uppercase px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-extrabold">Settled</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-slate-600">
                                    {{ $payment->recorded_by_name ?? ($payment->recorder?->name ?? 'Admin') }}
                                </td>
                                <td class="py-3.5 px-4 text-slate-500 max-w-xs truncate" title="{{ $payment->notes }}">
                                    @if ($payment->reference_number)
                                        <span class="font-mono text-[10px] text-slate-700 bg-slate-100 px-1 py-0.5 rounded-sm">Ref: {{ $payment->reference_number }}</span>
                                    @endif
                                    {{ $payment->notes ?: '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100">
                {{ $payments->links() }}
            </div>
        @endif
    </div>
</x-layouts.app>
