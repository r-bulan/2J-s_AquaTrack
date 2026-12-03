<x-layouts.app title="Payroll {{ $payroll->payroll_number }}">
    <x-page-header title="Payroll {{ $payroll->payroll_number }}" subtitle="Historical salary calculation, payment record, and financial expense synchronization">
        <div class="flex items-center gap-2 flex-wrap" x-data>
            <a
                href="{{ route('payrolls.index') }}"
                class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition"
            >
                &larr; Payroll History
            </a>
            <a
                href="{{ route('payrolls.pdf', $payroll) }}"
                class="px-3.5 py-2 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-bold border border-blue-200 transition"
            >
                Download PDF
            </a>
            <button
                type="button"
                @click="$dispatch('open-modal', 'edit-payroll-modal')"
                class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition cursor-pointer"
            >
                Edit Record
            </button>
            @if ($payroll->isUnpaid())
                <button
                    type="button"
                    @click="$dispatch('open-modal', 'mark-paid-modal')"
                    class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-md shadow-emerald-500/20 transition cursor-pointer"
                >
                    Mark as Paid
                </button>
            @else
                <form method="POST" action="{{ route('payrolls.reopen', $payroll) }}" onsubmit="return confirm('Reopen this payroll back to Unpaid? This will remove the linked Finance expense entry.');">
                    @csrf
                    <button type="submit" class="px-3.5 py-2 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-bold transition cursor-pointer">
                        Reopen to Unpaid
                    </button>
                </form>
            @endif
        </div>
    </x-page-header>

    @if ($errors->any())
        <div class="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
            <p class="font-bold">Action could not be completed:</p>
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
        <!-- Employee Snapshot Card -->
        <x-card title="Employee Snapshot" subtitle="Historical payee details preserved at payroll creation">
            <div class="space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold">Name:</span>
                    <span class="font-extrabold text-slate-900">{{ $payroll->employee_name }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold">Role / Type:</span>
                    <span class="font-bold text-slate-700">{{ $payroll->employee_role }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold">Contact Snapshot:</span>
                    <span class="text-slate-700">{{ $payroll->employee_contact ?: 'N/A' }}</span>
                </div>
                @if ($payroll->wage_rate_snapshot !== null)
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400 font-semibold">Daily Rate Snapshot:</span>
                        <span class="font-bold text-blue-700">₱{{ number_format((float) $payroll->wage_rate_snapshot, 2) }}</span>
                    </div>
                @endif
                <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                    <span class="text-slate-400 font-semibold">Salary Period:</span>
                    <span class="font-bold text-slate-800">{{ $payroll->formatted_period }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold">Period Dates:</span>
                    <span class="text-slate-600">{{ $payroll->period_start->format('M d, Y') }} – {{ $payroll->period_end->format('M d, Y') }}</span>
                </div>
                @if ($payroll->rider && $payroll->rider->name !== $payroll->employee_name)
                    <div class="p-2.5 rounded-xl bg-blue-50 border border-blue-100 text-[11px] text-blue-800">
                        Current linked rider name is <strong>{{ $payroll->rider->name }}</strong>. Historical payroll snapshot retains <strong>{{ $payroll->employee_name }}</strong>.
                    </div>
                @endif
            </div>
        </x-card>

        <!-- Earnings & Deductions Card -->
        <x-card title="Pay Computation" subtitle="Server-verified breakdown of compensation and deductions">
            <div class="space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Basic Salary</span>
                    <span class="font-bold text-slate-900">₱{{ number_format((float) $payroll->basic_salary, 2) }}</span>
                </div>
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-slate-500">Additional Compensation</span>
                        @if ($payroll->additional_compensation_notes)
                            <span class="block text-[10px] text-slate-400">{{ $payroll->additional_compensation_notes }}</span>
                        @endif
                    </div>
                    <span class="font-bold text-emerald-700">+₱{{ number_format((float) $payroll->additional_compensation, 2) }}</span>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                    <span class="font-bold text-slate-700">Gross Pay</span>
                    <span class="font-bold text-slate-900">₱{{ number_format((float) $payroll->gross_pay, 2) }}</span>
                </div>
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-slate-500">Deductions</span>
                        @if ($payroll->deduction_notes)
                            <span class="block text-[10px] text-slate-400">{{ $payroll->deduction_notes }}</span>
                        @endif
                    </div>
                    <span class="font-bold text-rose-700">-₱{{ number_format((float) $payroll->deductions, 2) }}</span>
                </div>
                <div class="flex items-center justify-between pt-3 border-t-2 border-slate-200">
                    <span class="text-sm font-extrabold text-slate-900">Net Pay</span>
                    <span class="text-xl font-black text-blue-700">₱{{ number_format((float) $payroll->net_pay, 2) }}</span>
                </div>
                @if ($payroll->notes)
                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-[11px] text-slate-600">
                        <strong>Notes:</strong> {{ $payroll->notes }}
                    </div>
                @endif
            </div>
        </x-card>

        <!-- Payment Status & Financial Integration Card -->
        <x-card title="Payment &amp; Finance Integration" subtitle="Cash outflow synchronization with Finance bookkeeping">
            <div class="space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold">Payment Status:</span>
                    <x-status-badge :status="$payroll->status" />
                </div>

                @if ($payroll->isPaid())
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400 font-semibold">Payment Date:</span>
                        <span class="font-bold text-slate-900">{{ $payroll->payment_date?->format('M d, Y') }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400 font-semibold">Payment Method:</span>
                        <span class="font-bold text-slate-800">{{ $payroll->payment_method }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400 font-semibold">Reference #:</span>
                        <span class="font-mono text-slate-700">{{ $payroll->reference_number ?: $payroll->payroll_number }}</span>
                    </div>
                    @if ($payroll->paidBy)
                        <div class="flex items-center justify-between">
                            <span class="text-slate-400 font-semibold">Recorded By:</span>
                            <span class="text-slate-700">{{ $payroll->paidBy->name }}</span>
                        </div>
                    @endif

                    @if ($payroll->transaction)
                        <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 space-y-1">
                            <p class="font-bold text-emerald-900">Linked Finance Expense</p>
                            <p class="text-[11px] text-emerald-800">
                                Transaction: <strong class="font-mono">TXN-{{ str_pad((string) $payroll->transaction->id, 5, '0', STR_PAD_LEFT) }}</strong>
                            </p>
                            <p class="text-[11px] text-emerald-800">
                                Category: <strong>{{ $payroll->transaction->category }}</strong> • ₱{{ number_format((float) $payroll->transaction->amount, 2) }}
                            </p>
                            <a href="{{ route('finance.index', ['type' => 'expense']) }}" class="inline-block mt-1 text-[11px] font-bold text-emerald-700 underline">
                                View in Finance &amp; Bookkeeping &rarr;
                            </a>
                        </div>
                    @endif
                @else
                    <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 space-y-1">
                        <p class="font-bold">Unpaid Payroll — Not Counted as Cash Outflow</p>
                        <p class="text-[11px]">No financial expense has been created yet. Mark this payroll as Paid when salary disbursement occurs to record a single linked expense transaction.</p>
                    </div>
                @endif
            </div>
        </x-card>
    </div>

    <!-- Edit Payroll Modal -->
    <x-modal name="edit-payroll-modal" title="Edit Payroll {{ $payroll->payroll_number }}" maxWidth="max-w-xl">
        <form method="POST" action="{{ route('payrolls.update', $payroll) }}" class="space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Period Start *</label>
                    <input type="date" name="period_start" value="{{ old('period_start', $payroll->period_start->toDateString()) }}" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Period End *</label>
                    <input type="date" name="period_end" value="{{ old('period_end', $payroll->period_end->toDateString()) }}" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Period Label</label>
                    <input type="text" name="period_label" value="{{ old('period_label', $payroll->period_label) }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Basic Salary (₱) *</label>
                    <input type="number" step="0.01" min="0" name="basic_salary" value="{{ old('basic_salary', $payroll->basic_salary) }}" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Additional Comp. (₱)</label>
                    <input type="number" step="0.01" min="0" name="additional_compensation" value="{{ old('additional_compensation', $payroll->additional_compensation) }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Deductions (₱)</label>
                    <input type="number" step="0.01" min="0" name="deductions" value="{{ old('deductions', $payroll->deductions) }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Additional Comp. Notes</label>
                    <input type="text" name="additional_compensation_notes" value="{{ old('additional_compensation_notes', $payroll->additional_compensation_notes) }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Deduction Notes</label>
                    <input type="text" name="deduction_notes" value="{{ old('deduction_notes', $payroll->deduction_notes) }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
            </div>

            @if ($payroll->isPaid())
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Date *</label>
                        <input type="date" name="payment_date" value="{{ old('payment_date', $payroll->payment_date?->toDateString()) }}" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Method *</label>
                        <select name="payment_method" required class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                            @foreach (\App\Models\Payroll::PAYMENT_METHODS as $method)
                                <option value="{{ $method }}" {{ old('payment_method', $payroll->payment_method) === $method ? 'selected' : '' }}>{{ $method }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Reference Number</label>
                    <input type="text" name="reference_number" value="{{ old('reference_number', $payroll->reference_number) }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Notes</label>
                    <input type="text" name="notes" value="{{ old('notes', $payroll->notes) }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" @click="$dispatch('close-modal', 'edit-payroll-modal')" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">Save Changes</button>
            </div>
        </form>
    </x-modal>

    @if ($payroll->isUnpaid())
        <x-modal name="mark-paid-modal" title="Mark Payroll Paid - {{ $payroll->payroll_number }}" maxWidth="max-w-md">
            <form method="POST" action="{{ route('payrolls.pay', $payroll) }}" class="space-y-4">
                @csrf
                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs space-y-1">
                    <p class="font-bold text-emerald-900">{{ $payroll->employee_name }}</p>
                    <p class="text-sm font-extrabold text-emerald-900">Net Pay: ₱{{ number_format((float) $payroll->net_pay, 2) }}</p>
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
                    <input type="text" name="reference_number" value="{{ $payroll->reference_number }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Notes (Optional)</label>
                    <input type="text" name="notes" value="{{ $payroll->notes }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs">
                </div>

                <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="$dispatch('close-modal', 'mark-paid-modal')" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">Confirm Payout</button>
                </div>
            </form>
        </x-modal>
    @endif
</x-layouts.app>
