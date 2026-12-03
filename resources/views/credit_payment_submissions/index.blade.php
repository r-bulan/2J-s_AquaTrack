<x-layouts.app title="Online Credit Payment Verifications">
    <x-page-header title="Online Credit Payment Verifications" subtitle="Review customer-submitted online debt payments, inspect proofs, and approve or reject settlements">
        <div class="flex items-center gap-2 flex-wrap">
            <a
                href="{{ route('payment-qr-codes.index') }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-semibold text-xs transition"
            >
                <span>Manage Payment QR Codes</span>
            </a>
            <a
                href="{{ route('credit-payments.index') }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition"
            >
                <span>Official Credit Repayments</span>
            </a>
            <a
                href="{{ route('customers.index') }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition"
            >
                <span>Customers</span>
            </a>
        </div>
    </x-page-header>

    @if ($errors->any())
        <div class="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
            <p class="font-bold">Verification Action Failed:</p>
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
        <x-stat-card
            title="Pending Verifications"
            value="{{ number_format($pendingCount) }}"
            subtext="Total pending amount: ₱{{ number_format($pendingAmount, 2) }}"
            iconBg="bg-amber-50 text-amber-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Approved Submissions"
            value="{{ number_format($approvedCount) }}"
            subtext="Verified &amp; settled: ₱{{ number_format($approvedAmount, 2) }}"
            iconBg="bg-emerald-50 text-emerald-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Rejected Submissions"
            value="{{ number_format($rejectedCount) }}"
            subtext="Declined without altering customer balance"
            iconBg="bg-rose-50 text-rose-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 mb-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-1.5 flex-wrap">
                <a
                    href="{{ route('credit-payment-submissions.index', ['status' => 'Pending', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $status === 'Pending' ? 'bg-amber-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Pending ({{ $pendingCount }})
                </a>
                <a
                    href="{{ route('credit-payment-submissions.index', ['status' => 'Approved', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $status === 'Approved' ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Approved ({{ $approvedCount }})
                </a>
                <a
                    href="{{ route('credit-payment-submissions.index', ['status' => 'Rejected', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $status === 'Rejected' ? 'bg-rose-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Rejected ({{ $rejectedCount }})
                </a>
                <a
                    href="{{ route('credit-payment-submissions.index', ['status' => 'All', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition {{ $status === 'All' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    All Submissions
                </a>
            </div>

            <form method="GET" action="{{ route('credit-payment-submissions.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="status" value="{{ $status }}">
                <div class="relative w-full sm:w-64">
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search customer, ref #, submission #..."
                        class="w-full pl-9 pr-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 focus:outline-hidden focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    >
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
            </form>
        </div>
    </div>

    <!-- Submissions Table -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        @if ($submissions->isEmpty())
            <x-empty-state message="No online credit payment submissions match this filter." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-4 sm:px-6">Submitted</th>
                            <th class="py-3.5 px-4">Submission #</th>
                            <th class="py-3.5 px-4">Customer</th>
                            <th class="py-3.5 px-4 text-right">Submitted Amt</th>
                            <th class="py-3.5 px-4">Method &amp; Ref #</th>
                            <th class="py-3.5 px-4">Proof</th>
                            <th class="py-3.5 px-4">Status</th>
                            <th class="py-3.5 px-4 sm:px-6 text-right">Action / Audit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach ($submissions as $sub)
                            @php
                                $liveBalance = (float) ($sub->customer?->creditLedger?->amount_owed ?? 0);
                            @endphp
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="py-3.5 px-4 sm:px-6 text-slate-600 whitespace-nowrap">
                                    {{ $sub->created_at->format('M d, Y') }}
                                    <span class="block text-[10px] text-slate-400">{{ $sub->created_at->format('h:i A') }}</span>
                                </td>
                                <td class="py-3.5 px-4 font-mono font-bold text-slate-800 whitespace-nowrap">
                                    {{ $sub->submission_number }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="font-bold text-slate-800 block">{{ $sub->customer_name }}</span>
                                    <span class="text-[10px] {{ $liveBalance > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                                        Live Balance: ₱{{ number_format($liveBalance, 2) }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-right font-extrabold text-slate-900 whitespace-nowrap">
                                    ₱{{ number_format($sub->amount, 2) }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="font-semibold text-slate-700">{{ $sub->payment_method }}</span>
                                    <span class="block font-mono text-[10px] text-slate-500">Ref: {{ $sub->reference_number }}</span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <a
                                        href="{{ route('credit-payment-submissions.proof', $sub) }}"
                                        target="_blank"
                                        rel="noopener"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-[11px] transition"
                                    >
                                        View Proof
                                    </a>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <x-status-badge :status="$sub->status" />
                                </td>
                                <td class="py-3.5 px-4 sm:px-6 text-right whitespace-nowrap" x-data>
                                    <button
                                        type="button"
                                        @click="$dispatch('open-modal', 'review-submission-{{ $sub->id }}')"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg font-bold text-xs transition cursor-pointer {{ $sub->isPending() ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-700' }}"
                                    >
                                        {{ $sub->isPending() ? 'Review & Verify' : 'View Details' }}
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100">
                {{ $submissions->links() }}
            </div>
        @endif
    </div>

    <!-- Review & Verification Modals -->
    @foreach ($submissions as $sub)
        @php
            $liveBalance = (float) ($sub->customer?->creditLedger?->amount_owed ?? 0);
            $exceedsLive = (float) $sub->amount > $liveBalance;
        @endphp
        <x-modal name="review-submission-{{ $sub->id }}" title="Payment Verification — {{ $sub->submission_number }}" maxWidth="max-w-xl">
            <div class="space-y-4 text-xs">
                <div class="grid grid-cols-2 gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-100">
                    <div>
                        <span class="text-[10px] font-bold uppercase text-slate-400 block">Customer</span>
                        <span class="font-bold text-slate-900">{{ $sub->customer_name }}</span>
                        <span class="block text-[11px] text-slate-500 mt-0.5">Live Balance: <strong class="text-rose-600">₱{{ number_format($liveBalance, 2) }}</strong></span>
                    </div>
                    <div class="text-right">
                        <span class="text-[10px] font-bold uppercase text-slate-400 block">Submitted Amount</span>
                        <span class="text-lg font-black text-slate-900">₱{{ number_format($sub->amount, 2) }}</span>
                        <div class="mt-0.5"><x-status-badge :status="$sub->status" /></div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <span class="text-[10px] font-bold uppercase text-slate-400 block">Payment Method</span>
                        <span class="font-semibold text-slate-800">{{ $sub->payment_method }}</span>
                    </div>
                    <div>
                        <span class="text-[10px] font-bold uppercase text-slate-400 block">Submitted Reference #</span>
                        <span class="font-mono font-bold text-blue-700">{{ $sub->reference_number }}</span>
                    </div>
                </div>

                @if ($sub->customer_notes)
                    <div class="p-3 rounded-xl bg-slate-50 text-slate-600">
                        <strong class="text-slate-700 block mb-0.5">Customer Notes:</strong>
                        <span>{{ $sub->customer_notes }}</span>
                    </div>
                @endif

                <!-- Proof of Payment Inspection -->
                <div class="p-3.5 rounded-xl border border-slate-200 bg-white space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-700 uppercase text-[10px] tracking-wider">Uploaded Proof of Payment</span>
                        <a
                            href="{{ route('credit-payment-submissions.proof', $sub) }}"
                            target="_blank"
                            rel="noopener"
                            class="text-blue-600 hover:text-blue-800 font-semibold underline"
                        >
                            Open Full File
                        </a>
                    </div>
                    @if ($sub->isProofPdf())
                        <p class="text-slate-500">PDF Document ({{ $sub->proof_original_name ?: 'receipt.pdf' }}). Click "Open Full File" to inspect.</p>
                    @else
                        <div class="rounded-lg overflow-hidden border border-slate-100 bg-slate-50 max-h-64 flex items-center justify-center">
                            <img
                                src="{{ route('credit-payment-submissions.proof', $sub) }}"
                                alt="Proof of payment for {{ $sub->submission_number }}"
                                class="max-h-64 object-contain"
                            >
                        </div>
                    @endif
                </div>

                @if ($sub->isPending())
                    @if ($exceedsLive || $liveBalance <= 0)
                        <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 font-semibold">
                            Warning: Customer's live outstanding balance (₱{{ number_format($liveBalance, 2) }}) is less than the submitted amount (₱{{ number_format($sub->amount, 2) }}). Approval will be blocked unless balanced; you may reject with remarks.
                        </div>
                    @endif

                    <!-- Approve Form -->
                    <form method="POST" action="{{ route('credit-payment-submissions.approve', $sub) }}" class="p-3.5 rounded-xl bg-emerald-50/50 border border-emerald-200 space-y-3">
                        @csrf
                        <p class="font-bold text-emerald-900">Approve &amp; Record Official Repayment</p>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-emerald-800 mb-1">Owner Verification Notes (Optional)</label>
                            <input
                                type="text"
                                name="owner_notes"
                                maxlength="500"
                                placeholder="e.g. Verified in GCash merchant app"
                                class="w-full px-3 py-2 rounded-xl border border-emerald-200 bg-white text-xs text-slate-800"
                            >
                        </div>
                        <button
                            type="submit"
                            class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs transition cursor-pointer"
                        >
                            Approve Payment (₱{{ number_format($sub->amount, 2) }})
                        </button>
                    </form>

                    <!-- Reject Form -->
                    <form method="POST" action="{{ route('credit-payment-submissions.reject', $sub) }}" class="p-3.5 rounded-xl bg-rose-50/50 border border-rose-200 space-y-3">
                        @csrf
                        <p class="font-bold text-rose-900">Reject Payment Submission</p>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-rose-800 mb-1">Rejection Remarks (Required) *</label>
                            <textarea
                                name="rejection_remarks"
                                rows="2"
                                required
                                minlength="3"
                                maxlength="500"
                                placeholder="e.g. Reference number not found in GCash statement, or screenshot unreadable."
                                class="w-full px-3 py-2 rounded-xl border border-rose-200 bg-white text-xs text-slate-800"
                            ></textarea>
                        </div>
                        <button
                            type="submit"
                            class="w-full py-2.5 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-xs transition cursor-pointer"
                        >
                            Reject Submission
                        </button>
                    </form>
                @else
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Reviewed By:</span>
                            <span class="font-bold text-slate-800">{{ $sub->reviewed_by_name ?? 'Admin' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Reviewed At:</span>
                            <span class="font-semibold text-slate-700">{{ $sub->reviewed_at?->format('M d, Y h:i A') ?? '—' }}</span>
                        </div>
                        @if ($sub->creditPayment)
                            <div class="flex justify-between">
                                <span class="text-slate-500">Official Receipt #:</span>
                                <span class="font-mono font-bold text-emerald-700">{{ $sub->creditPayment->payment_number }}</span>
                            </div>
                        @endif
                        @if ($sub->rejection_remarks)
                            <div class="pt-2 border-t border-slate-200 text-rose-700">
                                <strong class="block text-[10px] uppercase">Rejection Remarks:</strong>
                                <span>{{ $sub->rejection_remarks }}</span>
                            </div>
                        @endif
                    </div>
                @endif

                <div class="pt-2 flex justify-end">
                    <button type="button" @click="$dispatch('close-modal', 'review-submission-{{ $sub->id }}')" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs">Close</button>
                </div>
            </div>
        </x-modal>
    @endforeach
</x-layouts.app>
