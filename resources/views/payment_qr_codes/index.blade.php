<x-layouts.app title="Payment QR Codes">
    <x-page-header title="Online Payment QR Codes" subtitle="Upload and manage station QR codes displayed to customers for credit repayments">
        <div class="flex items-center gap-2 flex-wrap">
            <a
                href="{{ route('credit-payment-submissions.index') }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs transition"
            >
                <span>Payment Verifications</span>
            </a>
            <button
                type="button"
                x-data
                x-on:click="$dispatch('open-modal', 'add-qr-code-modal')"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm shadow-md shadow-blue-500/20 transition cursor-pointer"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span>Add Payment QR Code</span>
            </button>
        </div>
    </x-page-header>

    @if ($errors->any())
        <div class="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
            <p class="font-bold">Could not save payment QR code:</p>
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
            title="Total QR Options"
            value="{{ number_format($totalCount) }}"
            subtext="Configured station payment channels"
            iconBg="bg-slate-100 text-slate-700"
        />
        <x-stat-card
            title="Enabled for Customers"
            value="{{ number_format($enabledCount) }}"
            subtext="Visible in customer credit payment portal"
            iconBg="bg-emerald-50 text-emerald-600"
        />
        <x-stat-card
            title="Disabled / Hidden"
            value="{{ number_format($disabledCount) }}"
            subtext="Hidden from customer payment selection"
            iconBg="bg-amber-50 text-amber-600"
        />
    </div>

    <!-- QR Codes Grid -->
    @if ($qrCodes->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-8">
            <x-empty-state message="No payment QR codes uploaded yet. Click 'Add Payment QR Code' to configure GCash, Maya, or Bank Transfer options for customers." />
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach ($qrCodes as $qr)
                <div class="bg-white rounded-2xl border {{ $qr->is_enabled ? 'border-slate-100' : 'border-slate-200 bg-slate-50/40' }} shadow-sm overflow-hidden flex flex-col">
                    <div class="p-5 border-b border-slate-100 flex items-start justify-between gap-3">
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">{{ $qr->provider_name }}</h3>
                            @if ($qr->account_name)
                                <p class="text-xs font-semibold text-slate-600 mt-0.5">{{ $qr->account_name }}</p>
                            @endif
                            @if ($qr->account_number)
                                <p class="text-[11px] font-mono text-slate-500">{{ $qr->account_number }}</p>
                            @endif
                        </div>
                        <x-status-badge :status="$qr->is_enabled ? 'Active' : 'Inactive'">
                            {{ $qr->is_enabled ? 'Enabled' : 'Disabled' }}
                        </x-status-badge>
                    </div>

                    <!-- QR Preview -->
                    <div class="p-5 bg-slate-50/70 flex items-center justify-center border-b border-slate-100">
                        <img
                            src="{{ route('payment-qr-codes.image', $qr) }}"
                            alt="{{ $qr->provider_name }} QR Code"
                            class="w-44 h-44 object-contain rounded-xl bg-white p-2 border border-slate-200 shadow-xs {{ $qr->is_enabled ? '' : 'opacity-50 grayscale' }}"
                        >
                    </div>

                    <div class="p-5 flex-1 flex flex-col justify-between space-y-4 text-xs">
                        <div class="space-y-2">
                            @if ($qr->instructions)
                                <div class="p-3 rounded-xl bg-blue-50/60 border border-blue-100 text-blue-900">
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-blue-700 mb-0.5">Payment Instructions</span>
                                    <p class="leading-relaxed">{{ $qr->instructions }}</p>
                                </div>
                            @else
                                <p class="text-slate-400 italic">No special instructions provided.</p>
                            @endif
                            <p class="text-[11px] text-slate-400">
                                Order #{{ $qr->display_order }} &middot; {{ $qr->submissions_count }} linked submission(s)
                            </p>
                        </div>

                        <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2 flex-wrap" x-data>
                            <form method="POST" action="{{ route('payment-qr-codes.toggle', $qr) }}">
                                @csrf
                                <button
                                    type="submit"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer {{ $qr->is_enabled ? 'bg-amber-50 hover:bg-amber-100 text-amber-800' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800' }}"
                                >
                                    {{ $qr->is_enabled ? 'Disable' : 'Enable' }}
                                </button>
                            </form>

                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="$dispatch('open-modal', 'edit-qr-code-{{ $qr->id }}')"
                                    class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition cursor-pointer"
                                >
                                    Edit / Replace
                                </button>

                                <form
                                    method="POST"
                                    action="{{ route('payment-qr-codes.destroy', $qr) }}"
                                    onsubmit="return confirm('Delete this QR code? Existing pending and approved payment submissions will be preserved.');"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        class="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-xs transition cursor-pointer"
                                    >
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Edit / Replace QR Modal -->
                <x-modal name="edit-qr-code-{{ $qr->id }}" title="Edit Payment QR Code — {{ $qr->provider_name }}" maxWidth="max-w-lg">
                    <form method="POST" action="{{ route('payment-qr-codes.update', $qr) }}" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Provider / Name *</label>
                                <input type="text" name="provider_name" value="{{ $qr->provider_name }}" list="qr-providers" required maxlength="100" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Display Order</label>
                                <input type="number" name="display_order" value="{{ $qr->display_order }}" min="0" max="999" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Account Name</label>
                                <input type="text" name="account_name" value="{{ $qr->account_name }}" maxlength="150" placeholder="e.g. Two J's Water Station" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Account / Mobile #</label>
                                <input type="text" name="account_number" value="{{ $qr->account_number }}" maxlength="100" placeholder="e.g. 0917-555-1234" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Instructions</label>
                            <textarea name="instructions" rows="2" maxlength="1000" placeholder="Instructions shown to customers..." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800">{{ $qr->instructions }}</textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Replace QR Image (Optional)</label>
                            <input
                                type="file"
                                name="qr_image"
                                accept=".jpg,.jpeg,.png,.webp"
                                class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 border border-slate-200 rounded-xl p-1"
                            >
                            <p class="mt-1 text-[11px] text-slate-400">Leave blank to keep current QR image. Accepted: JPG, PNG, WEBP (Max 5MB).</p>
                        </div>

                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                            <input type="hidden" name="is_enabled" value="0">
                            <input type="checkbox" name="is_enabled" value="1" {{ $qr->is_enabled ? 'checked' : '' }} class="rounded text-blue-600">
                            <span>Enabled (Visible to customers)</span>
                        </label>

                        <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                            <button type="button" @click="$dispatch('close-modal', 'edit-qr-code-{{ $qr->id }}')" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Cancel</button>
                            <button type="submit" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer">Save Changes</button>
                        </div>
                    </form>
                </x-modal>
            @endforeach
        </div>
    @endif

    <datalist id="qr-providers">
        <option value="GCash">
        <option value="Maya">
        <option value="Bank Transfer">
        <option value="GoTyme">
        <option value="BPI">
        <option value="BDO">
    </datalist>

    <!-- Add Payment QR Code Modal -->
    <x-modal name="add-qr-code-modal" title="Upload Payment QR Code" maxWidth="max-w-lg">
        <form method="POST" action="{{ route('payment-qr-codes.store') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Provider *</label>
                    <input type="text" name="provider_name" list="qr-providers" required maxlength="100" placeholder="e.g. GCash, Maya, BPI" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Display Order</label>
                    <input type="number" name="display_order" value="0" min="0" max="999" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Account Name</label>
                    <input type="text" name="account_name" maxlength="150" placeholder="e.g. Two J's Water Station" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Account / Mobile #</label>
                    <input type="text" name="account_number" maxlength="100" placeholder="e.g. 0917-555-1234" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Payment Instructions</label>
                <textarea name="instructions" rows="2" maxlength="1000" placeholder="e.g. Scan QR code, send exact amount, and upload your receipt screenshot." class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800"></textarea>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">QR Code Image *</label>
                <input
                    type="file"
                    name="qr_image"
                    accept=".jpg,.jpeg,.png,.webp"
                    required
                    class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 border border-slate-200 rounded-xl p-1"
                >
                <p class="mt-1 text-[11px] text-slate-400">Accepted: JPG, JPEG, PNG, or WEBP (Max 5MB).</p>
            </div>

            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                <input type="hidden" name="is_enabled" value="0">
                <input type="checkbox" name="is_enabled" value="1" checked class="rounded text-blue-600">
                <span>Enable immediately for customers</span>
            </label>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" @click="$dispatch('close-modal', 'add-qr-code-modal')" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer">Upload QR Code</button>
            </div>
        </form>
    </x-modal>
</x-layouts.app>
