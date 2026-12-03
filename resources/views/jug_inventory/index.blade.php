<x-layouts.app title="Owner Jug Inventory">
    <x-page-header title="Owner Jug Inventory" subtitle="Station-owned container fleet, customer balances, rider dispatches, and reconciliation">
        <div class="flex items-center gap-2 flex-wrap">
            <button
                type="button"
                x-data
                x-on:click="$dispatch('open-modal', 'reconcile-jugs-modal')"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-sm transition cursor-pointer"
            >
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                </svg>
                <span>Reconcile Physical Count</span>
            </button>
            <button
                type="button"
                x-data
                x-on:click="$dispatch('open-modal', 'adjust-jug-inventory-modal')"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm shadow-md shadow-blue-500/20 transition cursor-pointer"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                </svg>
                <span>Record Adjustment</span>
            </button>
        </div>
    </x-page-header>

    @if ($errors->any())
        <div class="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
            <p class="font-bold">Could not complete the jug inventory action:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Fleet Overview KPI Cards (6 Metrics) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
        <x-stat-card
            title="Total Owned Jugs"
            value="{{ number_format($total_owned_jugs) }}"
            subtext="Usable: {{ number_format($usable_jugs) }} | Non-Usable: {{ number_format($non_usable_jugs) }}"
            iconBg="bg-slate-100 text-slate-700"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Available at Station"
            value="{{ number_format($available_jugs) }}"
            subtext="Usable on-site | Pending orders: {{ number_format($pending_order_jugs) }} jugs"
            iconBg="bg-emerald-50 text-emerald-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="With Customers"
            value="{{ number_format($jugs_with_customers) }}"
            subtext="Across {{ $customers_with_jugs_count }} customer(s) via jug ledgers"
            iconBg="bg-blue-50 text-blue-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Assigned to Riders"
            value="{{ number_format($jugs_with_riders) }}"
            subtext="Across {{ $active_rider_deliveries_count }} active Assigned / En Route delivery(ies)"
            iconBg="bg-cyan-50 text-cyan-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Damaged Jugs"
            value="{{ number_format($damaged_jugs) }}"
            subtext="Non-usable — excluded from available station stock"
            iconBg="bg-amber-50 text-amber-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Missing / Unaccounted"
            value="{{ number_format($missing_jugs) }}"
            subtext="Non-usable — flagged for recovery or write-off"
            iconBg="bg-rose-50 text-rose-600"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Inventory Reconciliation Summary Card -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 sm:p-6 mb-8">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <div>
                <h2 class="text-base font-bold text-slate-900">Fleet Reconciliation Summary</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Usable containers (Available + With Customers + Assigned to Riders) vs. Non-Usable containers (Damaged + Missing)
                </p>
            </div>
            <div class="flex items-center gap-3 flex-wrap">
                @if ($is_balanced)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                        Balanced ({{ number_format($accounted_total) }} / {{ number_format($total_owned_jugs) }})
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold bg-rose-100 text-rose-800 border border-rose-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-600"></span>
                        Discrepancy: {{ number_format($reconciliation_discrepancy) }} jug(s) over total owned
                    </span>
                @endif
                <span class="text-[11px] text-slate-500">
                    Last Reconciled:
                    <strong class="text-slate-700">{{ $inventory->last_reconciled_at ? $inventory->last_reconciled_at->format('M d, Y h:i A') : 'Not yet reconciled' }}</strong>
                </span>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 pt-4 text-xs">
            <!-- Usable Fleet Equation -->
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-100 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="font-bold text-slate-700 uppercase tracking-wider text-[11px]">Usable Jug Fleet</span>
                    <span class="font-extrabold text-emerald-700">{{ number_format($usable_jugs) }} Usable</span>
                </div>
                <div class="grid grid-cols-3 gap-2 pt-1 text-center">
                    <div class="p-2 rounded-lg bg-white border border-slate-200/70">
                        <span class="block text-[10px] text-slate-400 font-bold uppercase">At Station</span>
                        <span class="block text-sm font-black text-emerald-700 mt-0.5">{{ number_format($available_jugs) }}</span>
                    </div>
                    <div class="p-2 rounded-lg bg-white border border-slate-200/70">
                        <span class="block text-[10px] text-slate-400 font-bold uppercase">Customers</span>
                        <span class="block text-sm font-black text-blue-700 mt-0.5">{{ number_format($jugs_with_customers) }}</span>
                    </div>
                    <div class="p-2 rounded-lg bg-white border border-slate-200/70">
                        <span class="block text-[10px] text-slate-400 font-bold uppercase">Riders</span>
                        <span class="block text-sm font-black text-cyan-700 mt-0.5">{{ number_format($jugs_with_riders) }}</span>
                    </div>
                </div>
            </div>

            <!-- Non-Usable & Unaccounted Fleet -->
            <div class="p-4 rounded-xl bg-amber-50/40 border border-amber-100 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="font-bold text-amber-900 uppercase tracking-wider text-[11px]">Non-Usable / Unaccounted Jugs</span>
                    <span class="font-extrabold text-rose-700">{{ number_format($non_usable_jugs) }} Excluded</span>
                </div>
                <div class="grid grid-cols-2 gap-2 pt-1 text-center">
                    <div class="p-2 rounded-lg bg-white border border-amber-200/70">
                        <span class="block text-[10px] text-amber-600 font-bold uppercase">Damaged (Unusable)</span>
                        <span class="block text-sm font-black text-amber-700 mt-0.5">{{ number_format($damaged_jugs) }}</span>
                    </div>
                    <div class="p-2 rounded-lg bg-white border border-rose-200/70">
                        <span class="block text-[10px] text-rose-600 font-bold uppercase">Missing / Lost</span>
                        <span class="block text-sm font-black text-rose-700 mt-0.5">{{ number_format($missing_jugs) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Live Jug Distribution Breakdown (2 Columns) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
        <!-- Left: Jugs With Customers (from jug_ledgers) -->
        <x-card title="Jugs With Customers" subtitle="Live balances synced from customer jug ledgers">
            @if ($customerLedgers->isEmpty())
                <x-empty-state message="No customers currently hold station jugs." />
            @else
                <div class="overflow-x-auto max-h-80">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-100 text-slate-400 font-semibold uppercase text-[10px]">
                                <th class="py-2.5 px-3">Customer</th>
                                <th class="py-2.5 px-3">Last Borrowed</th>
                                <th class="py-2.5 px-3 text-right">Jugs Held</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($customerLedgers as $ledger)
                                <tr class="hover:bg-slate-50/50">
                                    <td class="py-2.5 px-3 font-semibold text-slate-800">
                                        <a href="{{ route('customers.index', ['search' => $ledger->customer_name]) }}" class="hover:text-blue-600 transition">
                                            {{ $ledger->customer_name }}
                                        </a>
                                    </td>
                                    <td class="py-2.5 px-3 text-slate-500 whitespace-nowrap">
                                        {{ $ledger->jugs_borrowed_date ? $ledger->jugs_borrowed_date->format('M d, Y') : 'N/A' }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-extrabold text-blue-700 whitespace-nowrap">
                                        {{ number_format($ledger->jugs_held) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        <!-- Right: Jugs Assigned to Riders (from active deliveries) -->
        <x-card title="Jugs Assigned to Riders" subtitle="Active Assigned and En Route delivery dispatches">
            @if ($riderDeliveries->isEmpty())
                <x-empty-state message="No jugs are currently assigned to riders." />
            @else
                <div class="overflow-x-auto max-h-80">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-100 text-slate-400 font-semibold uppercase text-[10px]">
                                <th class="py-2.5 px-3">Rider</th>
                                <th class="py-2.5 px-3">Order / Customer</th>
                                <th class="py-2.5 px-3">Status</th>
                                <th class="py-2.5 px-3 text-right">Jugs</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($riderDeliveries as $del)
                                <tr class="hover:bg-slate-50/50">
                                    <td class="py-2.5 px-3 font-semibold text-slate-800 whitespace-nowrap">
                                        {{ $del->rider_name ?? 'Unassigned' }}
                                    </td>
                                    <td class="py-2.5 px-3 text-slate-600">
                                        <span class="font-mono font-bold text-slate-700">#{{ $del->order_id }}</span> — {{ $del->customer_name }}
                                    </td>
                                    <td class="py-2.5 px-3 whitespace-nowrap">
                                        <x-status-badge :status="$del->status" />
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-extrabold text-cyan-700 whitespace-nowrap">
                                        {{ number_format($del->jug_count) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>

    <!-- Jug Inventory Movement & Adjustment History -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 mb-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 md:pb-0 scrollbar-none">
                <a
                    href="{{ route('jug-inventory.index', ['filter' => 'all', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition {{ $filter === 'all' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    All Movements
                </a>
                <a
                    href="{{ route('jug-inventory.index', ['filter' => 'manual', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition {{ $filter === 'manual' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Manual &amp; Reconciliations
                </a>
                <a
                    href="{{ route('jug-inventory.index', ['filter' => 'damaged_missing', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition {{ $filter === 'damaged_missing' ? 'bg-amber-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Damaged &amp; Missing
                </a>
                <a
                    href="{{ route('jug-inventory.index', ['filter' => 'operations', 'search' => $search]) }}"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition {{ $filter === 'operations' ? 'bg-cyan-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Orders &amp; Deliveries
                </a>
            </div>

            <form method="GET" action="{{ route('jug-inventory.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="filter" value="{{ $filter }}">
                <div class="relative w-full sm:w-64">
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search reason, customer, or user..."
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
        @if ($movements->isEmpty())
            <x-empty-state message="No jug inventory movements or adjustments recorded yet." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-4 sm:px-6">Date</th>
                            <th class="py-3.5 px-4">Movement Type</th>
                            <th class="py-3.5 px-4">Bucket / Quantity</th>
                            <th class="py-3.5 px-4 text-center">Change</th>
                            <th class="py-3.5 px-4 text-center">Station Avail</th>
                            <th class="py-3.5 px-4">Reason / Reference</th>
                            <th class="py-3.5 px-4 sm:px-6">Responsible User</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach ($movements as $m)
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="py-3.5 px-4 sm:px-6 font-medium text-slate-600 whitespace-nowrap">
                                    {{ $m->movement_date->format('M d, Y') }}
                                    <span class="block text-[10px] text-slate-400">{{ $m->created_at?->format('h:i A') }}</span>
                                </td>
                                <td class="py-3.5 px-4 font-bold text-slate-800 whitespace-nowrap">
                                    {{ $m->type_label }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="text-[10px] font-bold uppercase text-slate-400 block">{{ str_replace('_', ' ', $m->target_bucket) }}</span>
                                    <span class="font-semibold text-slate-700">{{ $m->previous_quantity }} &rarr; {{ $m->new_quantity }}</span>
                                </td>
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <span class="inline-flex px-2 py-0.5 rounded-full font-extrabold text-[11px] {{ $m->quantity_change > 0 ? 'bg-emerald-50 text-emerald-700' : ($m->quantity_change < 0 ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600') }}">
                                        {{ $m->quantity_change > 0 ? '+' . $m->quantity_change : $m->quantity_change }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center font-mono text-slate-600 whitespace-nowrap">
                                    {{ $m->previous_available }} &rarr; <strong class="text-slate-900">{{ $m->new_available }}</strong>
                                </td>
                                <td class="py-3.5 px-4 text-slate-600 max-w-sm">
                                    {{ $m->reason }}
                                    @if ($m->order_id)
                                        <span class="text-[10px] text-blue-600 font-semibold ml-1">(Order #{{ $m->order_id }})</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 sm:px-6 text-slate-700 font-medium whitespace-nowrap">
                                    {{ $m->recorded_by_name ?? 'System' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100">
                {{ $movements->links() }}
            </div>
        @endif
    </div>

    <!-- Record Owner Jug Adjustment Modal -->
    <x-modal name="adjust-jug-inventory-modal" title="Record Jug Inventory Adjustment" maxWidth="max-w-lg">
        <form
            method="POST"
            action="{{ route('jug-inventory.adjust') }}"
            x-data="{
                type: 'add_stock',
                quantity: 1,
                reason: '',
                available: {{ $available_jugs }},
                damaged: {{ $damaged_jugs }},
                missing: {{ $missing_jugs }},
                get maxAllowed() {
                    if (this.type === 'remove_stock' || this.type === 'marked_damaged' || this.type === 'marked_missing') {
                        return this.available;
                    }
                    if (this.type === 'restore_damaged' || this.type === 'dispose_damaged') {
                        return this.damaged;
                    }
                    if (this.type === 'recover_missing') {
                        return this.missing;
                    }
                    return null;
                },
                get exceedsMax() {
                    return this.maxAllowed !== null && (parseInt(this.quantity) || 0) > this.maxAllowed;
                }
            }"
            class="space-y-4"
        >
            @csrf

            <div class="grid grid-cols-3 gap-2 p-3 rounded-xl bg-slate-50 border border-slate-100 text-center text-xs">
                <div>
                    <span class="block text-[10px] font-bold uppercase text-slate-400">Available</span>
                    <span class="font-black text-emerald-700 text-sm">{{ number_format($available_jugs) }}</span>
                </div>
                <div>
                    <span class="block text-[10px] font-bold uppercase text-slate-400">Damaged</span>
                    <span class="font-black text-amber-700 text-sm">{{ number_format($damaged_jugs) }}</span>
                </div>
                <div>
                    <span class="block text-[10px] font-bold uppercase text-slate-400">Missing</span>
                    <span class="font-black text-rose-700 text-sm">{{ number_format($missing_jugs) }}</span>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Adjustment Type *</label>
                <select name="adjustment_type" x-model="type" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-800">
                    <option value="add_stock">Add / Purchase New Jugs (+Total Owned)</option>
                    <option value="remove_stock">Retire / Remove Usable Jugs (-Total Owned)</option>
                    <option value="marked_damaged">Mark Station Jugs as Damaged (+Damaged, -Available)</option>
                    <option value="restore_damaged">Repair / Restore Damaged Jugs (-Damaged, +Available)</option>
                    <option value="dispose_damaged">Dispose Damaged Jugs Permanently (-Damaged, -Total Owned)</option>
                    <option value="marked_missing">Mark Station Jugs as Missing (+Missing, -Available)</option>
                    <option value="recover_missing">Recover Missing Jugs (-Missing, +Available)</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Quantity (Jugs) *</label>
                    <input
                        type="number"
                        name="quantity"
                        x-model="quantity"
                        min="1"
                        :max="maxAllowed !== null ? maxAllowed : ''"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-900"
                    >
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Adjustment Date</label>
                    <input
                        type="date"
                        name="movement_date"
                        value="{{ now()->toDateString() }}"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800"
                    >
                </div>
            </div>

            <p x-show="exceedsMax" x-cloak class="text-xs font-semibold text-rose-600">
                Quantity exceeds the maximum allowed (<span x-text="maxAllowed"></span> jugs).
            </p>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Reason / Audit Notes *</label>
                <textarea
                    name="reason"
                    x-model="reason"
                    rows="2"
                    required
                    minlength="3"
                    placeholder="e.g. Purchased 20 new 5-gallon round jugs from supplier, cracked neck found..."
                    class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800"
                ></textarea>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" @click="$dispatch('close-modal', 'adjust-jug-inventory-modal')" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Cancel</button>
                <button
                    type="submit"
                    :disabled="!reason.trim() || exceedsMax || (parseInt(quantity) || 0) < 1"
                    class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-semibold cursor-pointer"
                >
                    Save Adjustment
                </button>
            </div>
        </form>
    </x-modal>

    <!-- Reconcile Physical Count Modal -->
    <x-modal name="reconcile-jugs-modal" title="Reconcile Physical Station Jug Count" maxWidth="max-w-lg">
        <form
            method="POST"
            action="{{ route('jug-inventory.reconcile') }}"
            x-data="{
                expected: {{ $raw_available }},
                physicalCount: {{ $available_jugs }},
                resolution: 'mark_missing',
                reason: '',
                get variance() {
                    return (parseInt(this.physicalCount) || 0) - this.expected;
                }
            }"
            class="space-y-4"
        >
            @csrf

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">System Expected Available at Station:</span>
                    <span class="font-bold text-slate-800" x-text="expected + ' jugs'"></span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Calculated Variance:</span>
                    <span
                        class="font-extrabold"
                        :class="variance === 0 ? 'text-emerald-600' : (variance > 0 ? 'text-blue-600' : 'text-rose-600')"
                        x-text="variance > 0 ? ('+' + variance + ' surplus') : (variance < 0 ? (variance + ' shortage') : '0 (Balanced)')"
                    ></span>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Physical Count *</label>
                    <input
                        type="number"
                        name="physical_available_count"
                        x-model="physicalCount"
                        min="0"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-900"
                    >
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Reconciliation Date</label>
                    <input
                        type="date"
                        name="movement_date"
                        value="{{ now()->toDateString() }}"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800"
                    >
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Variance Resolution Rule *</label>
                <select name="variance_resolution" x-model="resolution" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-800">
                    <option value="mark_missing">Shortage &rarr; Record as Missing Jugs (Recommended)</option>
                    <option value="recover_missing">Surplus &rarr; Recover Previously Missing Jugs First</option>
                    <option value="adjust_total">Variance &rarr; Adjust Total Owned Jugs Directly</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Reconciliation Notes *</label>
                <textarea
                    name="reason"
                    x-model="reason"
                    rows="2"
                    required
                    minlength="3"
                    placeholder="e.g. End-of-day physical station stack count by owner"
                    class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800"
                ></textarea>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" @click="$dispatch('close-modal', 'reconcile-jugs-modal')" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Cancel</button>
                <button
                    type="submit"
                    :disabled="!reason.trim() || (parseInt(physicalCount) < 0)"
                    class="px-5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-semibold cursor-pointer"
                >
                    Confirm Reconciliation
                </button>
            </div>
        </form>
    </x-modal>
</x-layouts.app>
