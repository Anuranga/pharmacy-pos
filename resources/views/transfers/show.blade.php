@extends('layouts.app')

@section('title', 'Internal Transfer Voucher ' . $stockTransfer->transfer_number)

@section('content')
<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Top Actions (No Print) -->
    <div class="no-print flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('transfers.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 inline-flex items-center gap-1.5">
            <i class="fa-solid fa-arrow-left"></i> Back to Transfer Audit Monitor
        </a>

        <div class="flex flex-wrap items-center gap-2">
            @if($stockTransfer->status === 'pending_approval')
                @if(auth()->user()->hasPermission('approve_stock_transfers'))
                <form method="POST" action="{{ route('transfers.approve', $stockTransfer->id) }}" class="inline"
                      onsubmit="confirmApproveVoucher(event)">
                    @csrf
                    <button type="submit"
                            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm cursor-pointer flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-check"></i>
                        <span>Approve &amp; Execute Transfer</span>
                    </button>
                </form>
                @endif

                @if(auth()->user()->hasPermission('edit_stock_transfers'))
                <a href="{{ route('transfers.edit', $stockTransfer->id) }}"
                   class="px-3.5 py-2 rounded-xl bg-sky-50 hover:bg-sky-600 text-sky-700 hover:text-white border border-sky-200 text-xs font-bold flex items-center gap-1.5">
                    <i class="fa-solid fa-pen-to-square"></i>
                    <span>Edit Transfer</span>
                </a>
                @endif

                @if(auth()->user()->hasPermission('reject_stock_transfers'))
                <form method="POST" action="{{ route('transfers.reject', $stockTransfer->id) }}" class="inline"
                      onsubmit="confirmRejectVoucher(event)">
                    @csrf
                    <input type="hidden" name="rejection_reason" value="">
                    <button type="submit"
                            class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-xs font-bold cursor-pointer flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-xmark"></i>
                        <span>Reject</span>
                    </button>
                </form>
                @endif
            @endif

            <button type="button" onclick="window.print()"
                    class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold cursor-pointer flex items-center gap-1.5">
                <i class="fa-solid fa-print"></i>
                <span>Print Voucher</span>
            </button>
        </div>
    </div>

    <!-- Printable Internal GRN / Stock Transfer Voucher -->
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pb-5 border-b border-slate-200">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-emerald-700">
                    {{ auth()->user()->tenant->name ?? 'PharmaCare Pharmacy' }}
                </div>
                <h1 class="text-2xl font-extrabold font-display text-slate-900 mt-0.5">
                    Inter-Branch Stock Transfer (Internal GRN)
                </h1>
                <div class="text-xs font-mono text-slate-500 mt-1">
                    Voucher No: <strong class="text-slate-900">{{ $stockTransfer->transfer_number }}</strong>
                    &bull; Date: <strong>{{ $stockTransfer->transfer_date->format('d M Y') }}</strong>
                </div>
            </div>
            <div class="text-left sm:text-right space-y-1">
                @if($stockTransfer->status === 'pending_approval')
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-300">
                        PENDING APPROVAL (STOCK NOT MOVED YET)
                    </span>
                @elseif($stockTransfer->status === 'completed')
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                        APPROVED &amp; COMPLETED (STOCK UPDATED)
                    </span>
                @elseif($stockTransfer->status === 'rejected')
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-300">
                        REJECTED (NO STOCK MOVED)
                    </span>
                @else
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700 border border-slate-300">
                        {{ strtoupper(str_replace('_', ' ', $stockTransfer->status)) }}
                    </span>
                @endif
                <div class="text-[11px] font-bold text-sky-700">Non-Monetary Internal Stock Movement (Rs. 0.00 Billing)</div>
            </div>
        </div>

        @if($stockTransfer->status === 'rejected' && $stockTransfer->rejection_reason)
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-xs text-rose-900">
            <strong>Rejection Reason:</strong> {{ $stockTransfer->rejection_reason }}
            @if($stockTransfer->rejector)
            <span class="text-rose-600 ml-2">&mdash; {{ $stockTransfer->rejector->name }} ({{ $stockTransfer->rejected_at?->format('d M Y, h:i A') }})</span>
            @endif
        </div>
        @endif

        <!-- Branch Route Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">From Branch (Source)</div>
                <div class="text-base font-extrabold text-slate-900">{{ $stockTransfer->fromBranch->name ?? '—' }}</div>
                <div class="font-mono text-slate-500">Code: {{ $stockTransfer->fromBranch->code ?? '—' }}</div>
                <div class="pt-1 text-slate-600">Requested by: <strong>{{ $stockTransfer->creator->name ?? '—' }}</strong></div>
                @if($stockTransfer->updater)
                <div class="text-slate-500">Last edited by: <strong>{{ $stockTransfer->updater->name }}</strong></div>
                @endif
            </div>

            <div class="p-4 rounded-2xl bg-sky-50/60 border border-sky-200 space-y-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-sky-700">To Branch (Internal GRN Destination)</div>
                <div class="text-base font-extrabold text-slate-900">{{ $stockTransfer->toBranch->name ?? '—' }}</div>
                <div class="font-mono text-slate-500">Code: {{ $stockTransfer->toBranch->code ?? '—' }}</div>
                <div class="pt-1 text-slate-600">
                    @if($stockTransfer->approver)
                        Approved by: <strong class="text-emerald-700">{{ $stockTransfer->approver->name }} ({{ $stockTransfer->approved_at?->format('d M Y, h:i A') }})</strong>
                    @elseif($stockTransfer->rejector)
                        Rejected by: <strong class="text-rose-700">{{ $stockTransfer->rejector->name }} ({{ $stockTransfer->rejected_at?->format('d M Y, h:i A') }})</strong>
                    @else
                        Approval Status: <strong class="text-amber-700">Awaiting Approval</strong>
                    @endif
                </div>
            </div>
        </div>

        <!-- Transferred Items Table -->
        <div class="overflow-x-auto border border-slate-200 rounded-2xl">
            <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">#</th>
                        <th class="py-3 px-4">SKU &amp; Item Name</th>
                        <th class="py-3 px-4 font-mono">Batch No</th>
                        <th class="py-3 px-4 font-mono">Expiry Date</th>
                        <th class="py-3 px-4 text-center">Transfer Qty</th>
                        <th class="py-3 px-4 text-right">Ref. Unit Cost</th>
                        <th class="py-3 px-4 text-right">Ref. Stock Value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @foreach($stockTransfer->items as $idx => $item)
                    <tr>
                        <td class="py-3 px-4 font-mono text-slate-400">{{ $idx + 1 }}</td>
                        <td class="py-3 px-4">
                            <div class="font-bold text-slate-900">{{ $item->product->brand_name ?? 'Item' }}</div>
                            <div class="text-[10px] font-mono text-emerald-700">{{ $item->product->sku ?? '' }}</div>
                        </td>
                        <td class="py-3 px-4 font-mono font-bold text-slate-800">{{ $item->batch_number }}</td>
                        <td class="py-3 px-4 font-mono">{{ $item->expiry_date->format('d/m/Y') }}</td>
                        <td class="py-3 px-4 text-center font-mono font-black text-emerald-800 text-sm">
                            {{ number_format($item->quantity) }} {{ $item->product->base_uom ?? 'Unit' }}
                        </td>
                        <td class="py-3 px-4 text-right font-mono text-slate-600">Rs. {{ number_format($item->unit_cost_snapshot, 2) }}</td>
                        <td class="py-3 px-4 text-right font-mono text-slate-800 font-semibold">
                            Rs. {{ number_format($item->quantity * (float) $item->unit_cost_snapshot, 2) }}
                        </td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-slate-50 font-bold border-t border-slate-200">
                    <tr>
                        <td colspan="4" class="py-3 px-4 text-right uppercase text-[11px] text-slate-500">Totals (Non-Monetary Internal Transfer):</td>
                        <td class="py-3 px-4 text-center font-mono text-sm text-emerald-800">{{ number_format($stockTransfer->total_quantity) }} Units</td>
                        <td></td>
                        <td class="py-3 px-4 text-right font-mono text-slate-900">Rs. {{ number_format($stockTransfer->reference_cost_value, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if($stockTransfer->notes)
        <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
            <strong class="text-slate-800">Notes:</strong> {{ $stockTransfer->notes }}
        </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function confirmApproveVoucher(event) {
    event.preventDefault();
    const form = event.target;
    Swal.fire({
        title: '',
        html: `
            <div class="text-left space-y-4">
                <div class="flex items-center gap-3 pb-3 border-b border-slate-100">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-400 text-white flex items-center justify-center shadow-lg shadow-emerald-500/25 shrink-0">
                        <i class="fa-solid fa-truck-ramp-box text-xl"></i>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-600">Internal GRN Approval</div>
                        <h3 class="text-lg font-extrabold text-slate-900 leading-tight">Approve Transfer {{ $stockTransfer->transfer_number }}?</h3>
                    </div>
                </div>

                <div class="flex items-center justify-between gap-2 p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                    <div class="flex-1 text-center">
                        <div class="text-[10px] font-bold uppercase text-slate-400">From Branch</div>
                        <div class="text-xs font-extrabold text-slate-800 mt-0.5">{{ addslashes($stockTransfer->fromBranch->name ?? 'Source') }}</div>
                    </div>
                    <div class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-arrow-right text-xs"></i>
                    </div>
                    <div class="flex-1 text-center">
                        <div class="text-[10px] font-bold uppercase text-sky-600">To Branch</div>
                        <div class="text-xs font-extrabold text-sky-800 mt-0.5">{{ addslashes($stockTransfer->toBranch->name ?? 'Destination') }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2.5 text-xs">
                    <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200">
                        <div class="text-[10px] font-bold uppercase text-emerald-700">Total Stock to Move</div>
                        <div class="text-base font-black font-mono text-emerald-900 mt-0.5">{{ number_format($stockTransfer->total_quantity) }} Units</div>
                        <div class="text-[10px] text-emerald-700/80">{{ $stockTransfer->total_items }} item line(s)</div>
                    </div>
                    <div class="p-3 rounded-xl bg-sky-50/70 border border-sky-200">
                        <div class="text-[10px] font-bold uppercase text-sky-700">Ref. Stock Cost</div>
                        <div class="text-base font-black font-mono text-sky-900 mt-0.5">Rs. {{ number_format($stockTransfer->reference_cost_value, 2) }}</div>
                        <div class="text-[10px] text-sky-700/80">Non-Monetary Movement</div>
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900 flex items-start gap-2">
                    <i class="fa-solid fa-shield-check text-amber-600 mt-0.5"></i>
                    <span>Approving will atomically <strong>deduct</strong> these batches from <strong>{{ addslashes($stockTransfer->fromBranch->name ?? '') }}</strong> and <strong>credit</strong> them to <strong>{{ addslashes($stockTransfer->toBranch->name ?? '') }}</strong>.</span>
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonColor: '#059669',
        cancelButtonColor: '#64748b',
        confirmButtonText: '<i class="fa-solid fa-circle-check mr-1.5"></i> Yes, Approve & Move Stock',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        customClass: {
            popup: 'rounded-3xl p-5',
            confirmButton: 'rounded-xl px-5 py-2.5 text-xs font-bold shadow-md',
            cancelButton: 'rounded-xl px-4 py-2.5 text-xs font-bold'
        }
    }).then((result) => {
        if (result.isConfirmed) {
            if (typeof window.showPageLoader === 'function') {
                window.showPageLoader('Approving Internal GRN...', 'Updating branch batch stock levels');
            }
            form.submit();
        }
    });
}

function confirmRejectVoucher(event) {
    event.preventDefault();
    const form = event.target;
    Swal.fire({
        title: '',
        html: `
            <div class="text-left space-y-3">
                <div class="flex items-center gap-3 pb-3 border-b border-slate-100">
                    <div class="w-11 h-11 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-circle-xmark text-xl"></i>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-rose-600">Decline Internal GRN</div>
                        <h3 class="text-base font-extrabold text-slate-900 leading-tight">Reject Transfer {{ $stockTransfer->transfer_number }}?</h3>
                    </div>
                </div>
                <p class="text-xs text-slate-600">No stock levels will be modified at either branch. Please enter an optional reason below:</p>
            </div>
        `,
        input: 'textarea',
        inputPlaceholder: 'e.g. Incorrect quantities, expired batch, or wrong destination branch...',
        inputAttributes: { rows: 2 },
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: '<i class="fa-solid fa-xmark mr-1.5"></i> Reject Transfer',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        customClass: {
            popup: 'rounded-3xl p-5',
            input: 'rounded-xl text-xs border-slate-300',
            confirmButton: 'rounded-xl px-5 py-2.5 text-xs font-bold shadow-md',
            cancelButton: 'rounded-xl px-4 py-2.5 text-xs font-bold'
        }
    }).then((result) => {
        if (result.isConfirmed) {
            form.querySelector('input[name="rejection_reason"]').value = result.value || '';
            form.submit();
        }
    });
}
</script>
@endpush
@endsection
