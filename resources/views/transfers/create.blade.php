@extends('layouts.app')

@section('title', 'New Inter-Branch Stock Transfer (Internal GRN)')

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
     x-data="branchTransferApp()">

    <!-- Top Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <a href="{{ route('transfers.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 inline-flex items-center gap-1.5">
                <i class="fa-solid fa-arrow-left"></i> Back to Inter-Branch Transfers
            </a>
            <h1 class="text-2xl font-extrabold font-display text-slate-900 tracking-tight mt-1 flex items-center gap-2">
                <i class="fa-solid fa-truck-arrow-right text-emerald-600"></i>
                <span>New Inter-Branch Stock Transfer (Internal GRN)</span>
            </h1>
        </div>
        <div class="px-3.5 py-2 rounded-2xl bg-sky-50 border border-sky-200 text-xs text-sky-900 font-semibold flex items-center gap-2">
            <i class="fa-solid fa-circle-info text-sky-600"></i>
            <span>Non-Monetary Movement &bull; Rs. 0.00 Revenue / Supplier AP Impact</span>
        </div>
    </div>

    @if($branches->count() < 2)
    <div class="bg-amber-50 border border-amber-300 rounded-3xl p-6 text-sm text-amber-900 space-y-2">
        <div class="font-bold flex items-center gap-2 text-base">
            <i class="fa-solid fa-triangle-exclamation text-amber-600"></i>
            <span>At least 2 Active Branches are required for Inter-Branch Stock Transfers</span>
        </div>
        <p class="text-xs">
            Your pharmacy currently has only <strong>{{ $branches->count() }}</strong> active branch.
            @if(auth()->user()->isAdmin())
            Go to <a href="{{ route('staff.index') }}" class="font-bold underline text-emerald-700">Staff &amp; Branches</a> and click <strong>+ Add Branch</strong> to create your second location.
            @else
            Please ask your Pharmacy Owner (Admin) to add another branch first.
            @endif
        </p>
    </div>
    @else
    <form method="POST" action="{{ route('transfers.store') }}" class="space-y-6">
        @csrf

        <!-- Step 1: Route & Transfer Mode -->
        <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm space-y-4">
            <h2 class="font-display font-bold text-sm text-slate-900 flex items-center gap-2 pb-2 border-b border-slate-100">
                <i class="fa-solid fa-route text-emerald-600"></i>
                <span>1. Select Source &amp; Destination Branches</span>
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">From Branch (Dispatching) *</label>
                    @if($lockedBranchId)
                        <input type="hidden" name="from_branch_id" value="{{ $lockedBranchId }}">
                        <div class="px-3 py-2.5 bg-slate-100 border border-slate-300 rounded-xl font-bold text-slate-800 flex items-center justify-between">
                            <span>{{ auth()->user()->activeBranch()?->name }}</span>
                            <i class="fa-solid fa-lock text-slate-400 text-[10px]"></i>
                        </div>
                    @else
                        <select name="from_branch_id" x-model="fromBranchId" @change="onSourceBranchChanged()" required
                                class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900 focus:bg-white focus:ring-2 focus:ring-emerald-500">
                            @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }} ({{ $b->code }})</option>
                            @endforeach
                        </select>
                    @endif
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">To Branch (Receiving Internal GRN) *</label>
                    <select name="to_branch_id" x-model="toBranchId" required
                            class="w-full px-3 py-2.5 bg-sky-50/50 border border-sky-300 rounded-xl font-bold text-slate-900 focus:bg-white focus:ring-2 focus:ring-emerald-500">
                        <option value="">-- Select Destination Branch --</option>
                        @foreach($branches as $b)
                        <option value="{{ $b->id }}" :disabled="String(fromBranchId) === '{{ $b->id }}'">
                            {{ $b->name }} ({{ $b->code }})
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Transfer Date *</label>
                    <input type="date" name="transfer_date" value="{{ old('transfer_date', date('Y-m-d')) }}" required
                           class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl font-mono font-semibold">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Stock Update Mode *</label>
                    <select name="transfer_mode" x-model="transferMode" required
                            class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-800">
                        <option value="completed">Instant Transfer (Update Both Branches Now)</option>
                        <option value="in_transit">Dispatch In-Transit (Destination Confirms Receipt)</option>
                    </select>
                </div>
            </div>

            <div class="text-xs">
                <label class="block font-semibold text-slate-700 mb-1">Transfer Notes / Dispatch Reference</label>
                <input type="text" name="notes" value="{{ old('notes') }}"
                       placeholder="e.g. Urgent stock replenishment for Town Center branch..."
                       class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500">
            </div>
        </div>

        <!-- Step 2: Search & Pick Batches from Source Branch -->
        <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2 border-b border-slate-100">
                <h2 class="font-display font-bold text-sm text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-boxes-stacked text-emerald-600"></i>
                    <span>2. Select Items &amp; Batches Available at Source Branch</span>
                </h2>
                <span class="text-[11px] font-mono text-slate-500">
                    Showing live positive stock batches at selected source branch
                </span>
            </div>

            <div class="relative">
                <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3.5 top-3"></i>
                <input type="text"
                       x-model="searchQuery"
                       @input.debounce.250ms="fetchSourceBatches()"
                       placeholder="Search drug name, SKU, barcode, or batch number at source branch..."
                       class="w-full pl-9 pr-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>

            <!-- Available Batches Quick-Add List -->
            <div class="max-h-60 overflow-y-auto border border-slate-200 rounded-2xl divide-y divide-slate-100 text-xs">
                <template x-if="loadingBatches">
                    <div class="p-6 text-center text-slate-400">
                        <i class="fa-solid fa-spinner fa-spin mr-1"></i> Loading source branch stock...
                    </div>
                </template>
                <template x-if="!loadingBatches && availableBatches.length === 0">
                    <div class="p-6 text-center text-slate-400">
                        No available positive-stock batches found at this source branch.
                    </div>
                </template>
                <template x-for="b in availableBatches" :key="b.batch_id">
                    <div class="px-4 py-2.5 hover:bg-emerald-50/50 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-900 truncate">
                                <span x-text="b.brand_name"></span>
                                <span class="font-mono text-[10px] text-emerald-700 ml-1" x-text="b.sku"></span>
                            </div>
                            <div class="text-[11px] text-slate-500 font-mono">
                                Batch: <strong class="text-slate-700" x-text="b.batch_number"></strong>
                                &bull; Exp: <span x-text="b.expiry_date"></span>
                                &bull; Cost: Rs. <span x-text="b.unit_cost.toFixed(2)"></span>
                            </div>
                        </div>
                        <div class="flex items-center gap-3 shrink-0">
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 font-mono font-bold text-[11px]">
                                Avail: <span x-text="b.available_qty"></span> <span x-text="b.base_uom"></span>
                            </span>
                            <button type="button"
                                    @click="addBatchToTransfer(b)"
                                    class="px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-emerald-600 text-white font-bold text-[11px] transition-colors cursor-pointer">
                                + Add
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- Step 3: Transfer Cart / Items to Move -->
        <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                <h2 class="font-display font-bold text-sm flex items-center gap-2">
                    <i class="fa-solid fa-clipboard-list text-emerald-400"></i>
                    <span>3. Items Queued for Internal Transfer (<span x-text="selectedItems.length"></span>)</span>
                </h2>
                <div class="text-xs font-mono">
                    Total Units: <strong class="text-emerald-400" x-text="totalUnits"></strong>
                    &nbsp;|&nbsp;
                    Ref. Cost (Non-Monetary): <strong class="text-sky-300">Rs. <span x-text="totalRefCost.toFixed(2)"></span></strong>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-4">Item / Medication</th>
                            <th class="py-3 px-4 font-mono">Batch &amp; Expiry</th>
                            <th class="py-3 px-4 text-center">Available</th>
                            <th class="py-3 px-4 text-center w-36">Transfer Qty *</th>
                            <th class="py-3 px-4 text-right">Ref. Stock Cost</th>
                            <th class="py-3 px-4 text-right">Remove</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-if="selectedItems.length === 0">
                            <tr>
                                <td colspan="6" class="py-10 text-center text-slate-400">
                                    Click <strong>+ Add</strong> on any source branch batch above to queue items for transfer.
                                </td>
                            </tr>
                        </template>
                        <template x-for="(item, idx) in selectedItems" :key="item.batch_id">
                            <tr class="hover:bg-slate-50">
                                <td class="py-3 px-4">
                                    <input type="hidden" :name="`items[${idx}][source_batch_id]`" :value="item.batch_id">
                                    <div class="font-bold text-slate-900" x-text="item.brand_name"></div>
                                    <div class="text-[10px] font-mono text-emerald-700" x-text="item.sku"></div>
                                </td>
                                <td class="py-3 px-4 font-mono text-slate-600">
                                    <div class="font-bold text-slate-800" x-text="item.batch_number"></div>
                                    <div class="text-[10px]" x-text="'Exp: ' + item.expiry_date"></div>
                                </td>
                                <td class="py-3 px-4 text-center font-mono font-bold text-slate-600">
                                    <span x-text="item.available_qty"></span> <span x-text="item.base_uom"></span>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <input type="number"
                                           :name="`items[${idx}][quantity]`"
                                           x-model.number="item.quantity"
                                           min="1"
                                           :max="item.available_qty"
                                           required
                                           class="w-24 px-2.5 py-1.5 text-center border border-emerald-400 bg-emerald-50/40 rounded-xl font-mono font-black text-slate-900 focus:bg-white focus:ring-2 focus:ring-emerald-500">
                                </td>
                                <td class="py-3 px-4 text-right font-mono text-slate-600">
                                    Rs. <span x-text="(item.quantity * item.unit_cost).toFixed(2)"></span>
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <button type="button" @click="removeItem(idx)"
                                            class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 cursor-pointer">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="p-5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="text-[11px] text-slate-500">
                    <i class="fa-solid fa-shield-check text-emerald-600 mr-1"></i>
                    Atomic stock movement: deducts source branch batch and credits destination branch batch with zero monetary billing impact.
                </div>
                <button type="submit"
                        :disabled="selectedItems.length === 0 || !toBranchId || String(fromBranchId) === String(toBranchId)"
                        class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-bold text-xs shadow-md transition-all cursor-pointer flex items-center gap-2">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span x-text="transferMode === 'completed' ? 'Execute Instant Branch Transfer' : 'Dispatch Internal GRN (In-Transit)'"></span>
                </button>
            </div>
        </div>
    </form>
    @endif
</div>

@push('scripts')
<script>
function branchTransferApp() {
    return {
        fromBranchId: '{{ $defaultFromBranchId }}',
        toBranchId: '',
        transferMode: 'completed',
        searchQuery: '',
        loadingBatches: false,
        availableBatches: [],
        selectedItems: [],

        init() {
            if (this.fromBranchId) {
                this.fetchSourceBatches();
            }
        },

        onSourceBranchChanged() {
            this.selectedItems = [];
            if (String(this.toBranchId) === String(this.fromBranchId)) {
                this.toBranchId = '';
            }
            this.fetchSourceBatches();
        },

        async fetchSourceBatches() {
            if (!this.fromBranchId) return;
            this.loadingBatches = true;
            try {
                const url = `{{ route('transfers.branch-batches') }}?branch_id=${encodeURIComponent(this.fromBranchId)}&q=${encodeURIComponent(this.searchQuery)}`;
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                this.availableBatches = data.batches || [];
            } catch (e) {
                this.availableBatches = [];
            } finally {
                this.loadingBatches = false;
            }
        },

        addBatchToTransfer(b) {
            const exists = this.selectedItems.find(i => i.batch_id === b.batch_id);
            if (exists) {
                if (exists.quantity < exists.available_qty) exists.quantity++;
                return;
            }
            this.selectedItems.push({
                batch_id: b.batch_id,
                sku: b.sku,
                brand_name: b.brand_name,
                base_uom: b.base_uom,
                batch_number: b.batch_number,
                expiry_date: b.expiry_date,
                available_qty: b.available_qty,
                unit_cost: b.unit_cost,
                quantity: 1
            });
        },

        removeItem(idx) {
            this.selectedItems.splice(idx, 1);
        },

        get totalUnits() {
            return this.selectedItems.reduce((sum, i) => sum + (parseInt(i.quantity, 10) || 0), 0);
        },

        get totalRefCost() {
            return this.selectedItems.reduce((sum, i) => sum + ((parseInt(i.quantity, 10) || 0) * (parseFloat(i.unit_cost) || 0)), 0);
        }
    };
}
</script>
@endpush
@endsection
