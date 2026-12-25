@extends('layouts.app')

@section('title', 'Edit Pending Transfer ' . $stockTransfer->transfer_number)

@section('content')
@php
    $initialItems = $stockTransfer->items->map(fn($it) => [
        'batch_id' => (int) $it->source_batch_id,
        'sku' => $it->product?->sku ?? '',
        'brand_name' => $it->product?->brand_name ?? 'Item',
        'base_uom' => $it->product?->base_uom ?? 'Unit',
        'batch_number' => $it->batch_number,
        'expiry_date' => $it->expiry_date ? $it->expiry_date->format('Y-m-d') : '',
        'available_qty' => (int) ($it->sourceBatch?->stock_quantity ?? $it->quantity),
        'unit_cost' => (float) $it->unit_cost_snapshot,
        'quantity' => (int) $it->quantity,
    ])->values();
@endphp

<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
     x-data="editTransferApp()">

    <!-- Top Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <a href="{{ route('transfers.show', $stockTransfer->id) }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 inline-flex items-center gap-1.5">
                <i class="fa-solid fa-arrow-left"></i> Back to Voucher {{ $stockTransfer->transfer_number }}
            </a>
            <h1 class="text-2xl font-extrabold font-display text-slate-900 tracking-tight mt-1 flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-sky-600"></i>
                <span>Edit Pending Transfer {{ $stockTransfer->transfer_number }}</span>
            </h1>
        </div>
        <span class="px-3 py-1.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 text-xs font-bold">
            <i class="fa-solid fa-clock mr-1"></i> Pending Approval (Editable)
        </span>
    </div>

    <form method="POST" action="{{ route('transfers.update', $stockTransfer->id) }}" class="space-y-6">
        @csrf
        @method('PUT')

        <!-- Route & Details -->
        <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">From Branch (Source) *</label>
                    @if($lockedBranchId)
                        <input type="hidden" name="from_branch_id" value="{{ $stockTransfer->from_branch_id }}">
                        <div class="px-3 py-2.5 bg-slate-100 border border-slate-300 rounded-xl font-bold text-slate-800">
                            {{ $stockTransfer->fromBranch->name ?? 'Branch' }}
                        </div>
                    @else
                        <select name="from_branch_id" x-model="fromBranchId" @change="onSourceBranchChanged()" required
                                class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900">
                            @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }} ({{ $b->code }})</option>
                            @endforeach
                        </select>
                    @endif
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">To Branch (Destination) *</label>
                    <select name="to_branch_id" x-model="toBranchId" required
                            class="w-full px-3 py-2.5 bg-sky-50/50 border border-sky-300 rounded-xl font-bold text-slate-900">
                        @foreach($branches as $b)
                        <option value="{{ $b->id }}" :disabled="String(fromBranchId) === '{{ $b->id }}'">
                            {{ $b->name }} ({{ $b->code }})
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Transfer Date *</label>
                    <input type="date" name="transfer_date" value="{{ old('transfer_date', $stockTransfer->transfer_date->format('Y-m-d')) }}" required
                           class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl font-mono font-semibold">
                </div>
            </div>

            <div class="text-xs">
                <label class="block font-semibold text-slate-700 mb-1">Notes</label>
                <input type="text" name="notes" value="{{ old('notes', $stockTransfer->notes) }}"
                       class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
            </div>
        </div>

        <!-- Add More Batches -->
        <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm space-y-3">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3.5 top-3"></i>
                <input type="text"
                       x-model="searchQuery"
                       @input.debounce.250ms="fetchSourceBatches()"
                       placeholder="Search source branch batches to add more items..."
                       class="w-full pl-9 pr-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold focus:bg-white focus:ring-2 focus:ring-emerald-500">
            </div>

            <div class="max-h-52 overflow-y-auto border border-slate-200 rounded-2xl divide-y divide-slate-100 text-xs">
                <template x-for="b in availableBatches" :key="b.batch_id">
                    <div class="px-4 py-2 hover:bg-emerald-50/50 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-900 truncate" x-text="b.brand_name"></div>
                            <div class="text-[10px] text-slate-500 font-mono">
                                Batch: <strong x-text="b.batch_number"></strong> &bull; Exp: <span x-text="b.expiry_date"></span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-mono font-bold text-[10px]">
                                Avail: <span x-text="b.available_qty"></span>
                            </span>
                            <button type="button" @click="addBatch(b)"
                                    class="px-2.5 py-1 rounded-lg bg-slate-900 hover:bg-emerald-600 text-white font-bold text-[11px] cursor-pointer">
                                + Add
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- Queued Items -->
        <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-4">Item</th>
                            <th class="py-3 px-4 font-mono">Batch &amp; Expiry</th>
                            <th class="py-3 px-4 text-center">Available</th>
                            <th class="py-3 px-4 text-center w-36">Transfer Qty *</th>
                            <th class="py-3 px-4 text-right">Remove</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(item, idx) in selectedItems" :key="item.batch_id">
                            <tr>
                                <td class="py-3 px-4">
                                    <input type="hidden" :name="`items[${idx}][source_batch_id]`" :value="item.batch_id">
                                    <div class="font-bold text-slate-900" x-text="item.brand_name"></div>
                                    <div class="text-[10px] font-mono text-emerald-700" x-text="item.sku"></div>
                                </td>
                                <td class="py-3 px-4 font-mono text-slate-600">
                                    <div class="font-bold text-slate-800" x-text="item.batch_number"></div>
                                    <div class="text-[10px]" x-text="'Exp: ' + item.expiry_date"></div>
                                </td>
                                <td class="py-3 px-4 text-center font-mono font-bold text-slate-600" x-text="item.available_qty"></td>
                                <td class="py-3 px-4 text-center">
                                    <input type="number" :name="`items[${idx}][quantity]`" x-model.number="item.quantity"
                                           min="1" :max="item.available_qty" required
                                           class="w-24 px-2.5 py-1.5 text-center border border-emerald-400 rounded-xl font-mono font-black">
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <button type="button" @click="selectedItems.splice(idx, 1)"
                                            class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 cursor-pointer">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="p-5 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
                <a href="{{ route('transfers.show', $stockTransfer->id) }}" class="px-4 py-2 border border-slate-300 rounded-xl text-slate-600 text-xs font-bold">
                    Cancel
                </a>
                <button type="submit" :disabled="selectedItems.length === 0 || !toBranchId"
                        class="px-6 py-2 bg-sky-600 hover:bg-sky-700 disabled:opacity-50 text-white font-bold rounded-xl text-xs shadow-sm cursor-pointer">
                    <i class="fa-solid fa-floppy-disk mr-1"></i> Save Changes to Pending Transfer
                </button>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
function editTransferApp() {
    return {
        fromBranchId: '{{ $stockTransfer->from_branch_id }}',
        toBranchId: '{{ $stockTransfer->to_branch_id }}',
        searchQuery: '',
        availableBatches: [],
        selectedItems: @js($initialItems),

        init() {
            this.fetchSourceBatches();
        },
        onSourceBranchChanged() {
            this.selectedItems = [];
            if (String(this.toBranchId) === String(this.fromBranchId)) this.toBranchId = '';
            this.fetchSourceBatches();
        },
        async fetchSourceBatches() {
            const url = `{{ route('transfers.branch-batches') }}?branch_id=${encodeURIComponent(this.fromBranchId)}&q=${encodeURIComponent(this.searchQuery)}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            this.availableBatches = data.batches || [];
        },
        addBatch(b) {
            const exists = this.selectedItems.find(i => i.batch_id === b.batch_id);
            if (exists) {
                if (exists.quantity < exists.available_qty) exists.quantity++;
                return;
            }
            this.selectedItems.push({ ...b, quantity: 1 });
        }
    };
}
</script>
@endpush
@endsection
