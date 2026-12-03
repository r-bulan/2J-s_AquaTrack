<x-layouts.app title="Payroll Management">
    <x-page-header title="Payroll Management" subtitle="Manage employee and rider salaries, deductions, payment statuses, and expense synchronization">
        <div class="flex items-center gap-2.5 flex-wrap">
            <a
                href="{{ route('finance.index') }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs transition"
            >
                <span>Finance Bookkeeping</span>
            </a>
            <button
                type="button"
                x-data
                x-on:click="$dispatch('open-modal', 'create-payroll-modal')"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm shadow-md shadow-blue-500/20 transition cursor-pointer"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span>Create Payroll Record</span>
            </button>
        </div>
    </x-page-header>

    @if ($errors->any())
        <div class="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
            <p class="font-bold">Please fix the following error(s):</p>
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <x-stat-card
            title="Paid Payroll (Cash Outflow)"
            value="₱{{ number_format($totalPaidNet, 2) }}"
            subtext="{{ $paidCount }} {{ Str::plural('record', $paidCount) }} synced as Finance expenses"
            iconBg="bg-emerald-50 text-emerald-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Unpaid Payroll (Pending)"
            value="₱{{ number_format($totalUnpaidNet, 2) }}"
            subtext="NOT counted as cash outflow until paid"
            iconBg="bg-amber-50 text-amber-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Paid Records"
            value="{{ $paidCount }}"
            subtext="Disbursed salary payouts"
            iconBg="bg-blue-50 text-blue-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Pending Records"
            value="{{ $unpaidCount }}"
            subtext="Awaiting disbursement"
            iconBg="bg-slate-100 text-slate-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                </svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Filters Toolbar -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 mb-6">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 lg:pb-0 scrollbar-none">
                @foreach (['All', 'Unpaid', 'Paid'] as $st)
                    <a
                        href="{{ route('payrolls.index', ['status' => $st, 'search' => $search, 'period_start' => $periodStart, 'period_end' => $periodEnd]) }}"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition {{ $status === $st ? 'bg-blue-600 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                    >
                        {{ $st }}
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('payrolls.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="status" value="{{ $status }}">
                <input
                    type="date"
                    name="period_start"
                    value="{{ $periodStart }}"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs text-slate-700"
                    title="Filter from period start"
                >
                <span class="text-xs text-slate-400">to</span>
                <input
                    type="date"
                    name="period_end"
                    value="{{ $periodEnd }}"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs text-slate-700"
                    title="Filter to period end"
                >
                <div class="relative w-full sm:w-56">
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search employee, PAY #..."
                        class="w-full pl-9 pr-3.5 py-1.5 rounded-xl border border-slate-200 text-xs text-slate-800"
                    >
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold cursor-pointer">Filter</button>
                @if ($search || $periodStart || $periodEnd)
                    <a href="{{ route('payrolls.index', ['status' => $status]) }}" class="text-xs text-slate-500 hover:text-slate-800 px-2">Clear</a>
                @endif
            </form>
        </div>
    </div>

    <!-- Payroll History Table -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        @if ($payrolls->isEmpty())
            <x-empty-state message="No payroll records found matching your filters." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-4 sm:px-6">Payroll #</th>
                            <th class="py-3.5 px-4">Employee / Rider</th>
                            <th class="py-3.5 px-4">Salary Period</th>
                            <th class="py-3.5 px-4 text-right">Basic + Add'l</th>
                            <th class="py-3.5 px-4 text-right">Deductions</th>
                            <th class="py-3.5 px-4 text-right">Net Pay</th>
                            <th class="py-3.5 px-4">Status</th>
                            <th class="py-3.5 px-4">Payment &amp; Finance Ref</th>
                            <th class="py-3.5 px-4 sm:px-6 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($payrolls as $payroll)
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="py-3.5 px-4 sm:px-6 whitespace-nowrap">
                                    <a href="{{ route('payrolls.show', $payroll) }}" class="font-mono font-bold text-blue-700 hover:underline">
                                        {{ $payroll->payroll_number }}
                                    </a>
                                    @if ($payroll->is_duplicate_override)
                                        <span class="block text-[10px] font-semibold text-amber-700">Override Entry</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-bold text-slate-900">{{ $payroll->employee_name }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $payroll->employee_role }}</div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-semibold text-slate-800">{{ $payroll->formatted_period }}</div>
                                    <div class="text-[10px] text-slate-400">
                                        {{ $payroll->period_start->format('M d') }} – {{ $payroll->period_end->format('M d, Y') }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap text-slate-700">
                                    <div>₱{{ number_format((float) $payroll->basic_salary, 2) }}</div>
                                    @if ((float) $payroll->additional_compensation > 0)
                                        <div class="text-[10px] text-emerald-700 font-semibold">
                                            +₱{{ number_format((float) $payroll->additional_compensation, 2) }}
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap text-rose-700 font-medium">
                                    {{ (float) $payroll->deductions > 0 ? '-₱' . number_format((float) $payroll->deductions, 2) : '₱0.00' }}
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap font-extrabold text-slate-900">
                                    ₱{{ number_format((float) $payroll->net_pay, 2) }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <x-status-badge :status="$payroll->status" />
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    @if ($payroll->isPaid())
                                        <div class="font-semibold text-slate-800">
                                            {{ $payroll->payment_date?->format('M d, Y') }} • {{ $payroll->payment_method }}
                                        </div>
                                        @if ($payroll->transaction_id)
                                            <div class="text-[10px] font-mono text-emerald-700">
                                                TXN-{{ str_pad((string) $payroll->transaction_id, 5, '0', STR_PAD_LEFT) }} (Expense Recorded)
                                            </div>
                                        @endif
                                    @else
                                        <span class="text-slate-400 italic">Not yet paid (No expense)</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 sm:px-6 text-right whitespace-nowrap" x-data>
                                    <div class="inline-flex items-center gap-1.5">
                                        <a
                                            href="{{ route('payrolls.show', $payroll) }}"
                                            class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold transition"
                                        >
                                            View
                                        </a>
                                        @if ($payroll->isUnpaid())
                                            <button
                                                type="button"
                                                @click="$dispatch('open-modal', 'pay-payroll-modal-{{ $payroll->id }}')"
                                                class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold transition cursor-pointer"
                                            >
                                                Mark Paid
                                            </button>
                                        @endif
                                        <a
                                            href="{{ route('payrolls.pdf', $payroll) }}"
                                            class="px-2.5 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold transition"
                                        >
                                            PDF
                                        </a>
                                    </div>

                                    @if ($payroll->isUnpaid())
                                        <x-modal name="pay-payroll-modal-{{ $payroll->id }}" title="Mark Payroll Paid - {{ $payroll->payroll_number }}" maxWidth="max-w-md">
                                            <form method="POST" action="{{ route('payrolls.pay', $payroll) }}" class="space-y-4 text-left">
                                                @csrf
                                                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs space-y-1">
                                                    <p class="font-bold text-emerald-900">{{ $payroll->employee_name }} ({{ $payroll->employee_role }})</p>
                                                    <p class="text-emerald-800">Period: {{ $payroll->formatted_period }}</p>
                                                    <p class="text-sm font-extrabold text-emerald-900">Net Payout: ₱{{ number_format((float) $payroll->net_pay, 2) }}</p>
                                                    <p class="text-[11px] text-emerald-700">Marking as Paid will create one Finance Expense entry under Payroll.</p>
                                                </div>

                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                                    <div>
                                                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Date *</label>
                                                        <input type="date" name="payment_date" value="{{ now()->toDateString() }}" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                                                    </div>
                                                    <div>
                                                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Method *</label>
                                                        <select name="payment_method" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                                                            @foreach (\App\Models\Payroll::PAYMENT_METHODS as $method)
                                                                <option value="{{ $method }}">{{ $method }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </div>

                                                <div>
                                                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Reference Number (Optional)</label>
                                                    <input type="text" name="reference_number" placeholder="Voucher, GCash Ref, or Bank Ref..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                                                </div>

                                                <div>
                                                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Notes (Optional)</label>
                                                    <input type="text" name="notes" value="{{ $payroll->notes }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                                                </div>

                                                <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                                                    <button type="button" @click="$dispatch('close-modal', 'pay-payroll-modal-{{ $payroll->id }}')" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Cancel</button>
                                                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">Confirm Payout &amp; Record Expense</button>
                                                </div>
                                            </form>
                                        </x-modal>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100">
                {{ $payrolls->links() }}
            </div>
        @endif
    </div>

    <!-- Create Payroll Modal -->
    <x-modal name="create-payroll-modal" title="Create Payroll Record" maxWidth="max-w-2xl">
        <form
            method="POST"
            action="{{ route('payrolls.store') }}"
            x-data="{
                payeeType: '{{ old('payee_type', 'rider') }}',
                riderId: '{{ old('rider_id', '') }}',
                ridersMap: {{ Js::from($riders->keyBy('id')) }},
                basic: {{ (float) old('basic_salary', 0) }},
                additional: {{ (float) old('additional_compensation', 0) }},
                deductions: {{ (float) old('deductions', 0) }},
                status: '{{ old('status', 'Unpaid') }}',
                get selectedRider() {
                    return this.riderId && this.ridersMap[this.riderId] ? this.ridersMap[this.riderId] : null;
                },
                get grossPay() {
                    return Math.max(0, (parseFloat(this.basic) || 0) + (parseFloat(this.additional) || 0));
                },
                get netPay() {
                    return this.grossPay - (parseFloat(this.deductions) || 0);
                }
            }"
            class="space-y-4"
        >
            @csrf

            <!-- Payee Selection -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payee Category *</label>
                    <select name="payee_type" x-model="payeeType" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 font-semibold">
                        <option value="rider">Delivery Rider</option>
                        <option value="user">Staff / Admin Account</option>
                        <option value="staff">Station Employee (Custom Entry)</option>
                    </select>
                </div>

                <div x-show="payeeType === 'rider'">
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Select Rider *</label>
                    <select name="rider_id" x-model="riderId" :required="payeeType === 'rider'" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                        <option value="">-- Choose Rider --</option>
                        @foreach ($riders as $r)
                            <option value="{{ $r->id }}">{{ $r->name }} ({{ $r->status }})</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="payeeType === 'user'" x-cloak>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Select User Account *</label>
                    <select name="user_id" :required="payeeType === 'user'" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                        <option value="">-- Choose Staff User --</option>
                        @foreach ($staffUsers as $u)
                            <option value="{{ $u->id }}">{{ $u->name }} ({{ ucfirst($u->role) }})</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="payeeType === 'staff'" x-cloak>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Employee Name *</label>
                    <input type="text" name="employee_name" value="{{ old('employee_name') }}" :required="payeeType === 'staff'" placeholder="Full name..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                </div>
            </div>

            <!-- Rider Snapshot Info Banner -->
            <template x-if="payeeType === 'rider' && selectedRider">
                <div class="p-3 rounded-xl bg-blue-50/75 border border-blue-100 text-xs flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-bold text-blue-900" x-text="selectedRider.name"></span>
                        <span class="text-blue-700 ml-2">Daily Wage Rate: <strong x-text="'₱' + Number(selectedRider.wage_rate || 0).toFixed(2)"></strong></span>
                    </div>
                    <div class="text-amber-800 font-semibold">
                        Cash Advance Balance: <span x-text="'₱' + Number(selectedRider.cash_advance || 0).toFixed(2)"></span>
                    </div>
                </div>
            </template>

            <!-- Custom Staff Role & Contact -->
            <div x-show="payeeType === 'staff'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Role / Position</label>
                    <input type="text" name="employee_role" value="{{ old('employee_role', 'Station Helper') }}" placeholder="e.g., Refiller, Cashier..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Contact Info (Optional)</label>
                    <input type="text" name="employee_contact" value="{{ old('employee_contact') }}" placeholder="Phone or email..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
            </div>

            <!-- Salary Period -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Period Start *</label>
                    <input type="date" name="period_start" value="{{ old('period_start', now()->startOfMonth()->toDateString()) }}" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Period End *</label>
                    <input type="date" name="period_end" value="{{ old('period_end', now()->toDateString()) }}" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Period Label (Optional)</label>
                    <input type="text" name="period_label" value="{{ old('period_label') }}" placeholder="e.g., Dec 1–15 Payroll" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
            </div>

            <!-- Compensation & Deductions -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Basic Salary (₱) *</label>
                    <input type="number" step="0.01" min="0" name="basic_salary" x-model.number="basic" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Additional Comp. (₱)</label>
                    <input type="number" step="0.01" min="0" name="additional_compensation" x-model.number="additional" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold text-emerald-700">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Deductions (₱)</label>
                    <input type="number" step="0.01" min="0" name="deductions" x-model.number="deductions" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold text-rose-700">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Additional Comp. Notes</label>
                    <input type="text" name="additional_compensation_notes" value="{{ old('additional_compensation_notes') }}" placeholder="Overtime, delivery bonus, allowance..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Deduction Notes</label>
                    <input type="text" name="deduction_notes" value="{{ old('deduction_notes') }}" placeholder="Cash advance offset, absences..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
            </div>

            <!-- Live Pay Summary -->
            <div class="p-3.5 rounded-xl border text-xs flex flex-wrap items-center justify-between gap-3" :class="netPay <= 0 ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-slate-50 border-slate-200 text-slate-800'">
                <div>
                    <span>Gross Pay: <strong x-text="'₱' + grossPay.toFixed(2)"></strong></span>
                    <span class="mx-2 text-slate-300">|</span>
                    <span>Deductions: <strong class="text-rose-700" x-text="'-₱' + (parseFloat(deductions) || 0).toFixed(2)"></strong></span>
                </div>
                <div class="text-base font-extrabold" :class="netPay <= 0 ? 'text-rose-700' : 'text-blue-700'">
                    Net Pay: <span x-text="'₱' + netPay.toFixed(2)"></span>
                </div>
            </div>

            <!-- Payment Status -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Status *</label>
                    <select name="status" x-model="status" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold">
                        <option value="Unpaid">Unpaid (Pending — No Expense)</option>
                        <option value="Paid">Paid (Record Finance Expense)</option>
                    </select>
                </div>

                <div x-show="status === 'Paid'" x-cloak>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Date *</label>
                    <input type="date" name="payment_date" value="{{ old('payment_date', now()->toDateString()) }}" :required="status === 'Paid'" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>

                <div x-show="status === 'Paid'" x-cloak>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Method *</label>
                    <select name="payment_method" :required="status === 'Paid'" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                        @foreach (\App\Models\Payroll::PAYMENT_METHODS as $method)
                            <option value="{{ $method }}">{{ $method }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Reference # (Optional)</label>
                    <input type="text" name="reference_number" value="{{ old('reference_number') }}" placeholder="Voucher or transaction ref..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payroll Notes (Optional)</label>
                    <input type="text" name="notes" value="{{ old('notes') }}" placeholder="Additional remarks..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
            </div>

            <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer">
                <input type="hidden" name="allow_duplicate" value="0">
                <input type="checkbox" name="allow_duplicate" value="1" class="rounded border-slate-300 text-blue-600">
                <span>Allow duplicate payroll for this employee &amp; period (only if intentional extra payout)</span>
            </label>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" @click="$dispatch('close-modal', 'create-payroll-modal')" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Cancel</button>
                <button type="submit" :disabled="netPay <= 0" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-xs font-bold shadow-md shadow-blue-500/20 cursor-pointer">Save Payroll Record</button>
            </div>
        </form>
    </x-modal>
</x-layouts.app>
