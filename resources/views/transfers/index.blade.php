@extends('layouts.app')

@section('title', 'Inter-Branch Stock Transfers (Internal GRN)')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-sky-100 text-sky-800 border border-sky-300">
                    Internal GRN &bull; Approval Workflow &bull; Non-Monetary
                </span>
                @if($lockedBranchId)
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                    <i class="fa-solid fa-location-dot mr-1"></i>{{ auth()->user()->activeBranch()?->name }}
                </span>
                @endif
            </div>
            <h1 class="text-2xl font-extrabold font-display text-slate-900 tracking-tight mt-1 flex items-center gap-2">
                <i class="fa-solid fa-right-left text-emerald-600"></i>
                <span>Inter-Branch Stock Transfer Audit Monitor</span>
            </h1>
            <p class="ui-subheading text-xs text-slate-500 mt-0.5">
                Transfer requests stay in <strong>Pending Approval</strong> with zero stock change until an authorized user approves them. Non-monetary movement (Rs. 0.00 Revenue/AP impact).
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(auth()->user()->isAdmin())
            <a href="{{ route('staff.index') }}"
               class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold flex items-center gap-1.5">
                <i class="fa-solid fa-code-branch text-sky-600"></i>
                <span>Branches &amp; Privileges</span>
            </a>
            @endif
            @if(auth()->user()->hasPermission('create_stock_transfers'))
            <a href="{{ route('transfers.create') }}"
               class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm flex items-center gap-2">
                <i class="fa-solid fa-plus"></i>
                <span>+ New Transfer Request</span>
            </a>
            @endif
        </div>
    </div>

    <!-- Summary KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-amber-300 bg-amber-50/40 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700">Pending Approval</span>
            <div class="text-2xl font-black font-mono text-amber-700 mt-1">{{ number_format($stats['pending_count']) }}</div>
            <span class="text-[11px] text-amber-700/80">Awaiting review (no stock moved yet)</span>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-emerald-200 bg-emerald-50/30 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">Approved &amp; Completed</span>
            <div class="text-2xl font-black font-mono text-emerald-800 mt-1">{{ number_format($stats['completed_count']) }}</div>
            <span class="text-[11px] text-emerald-700/80">Units moved: <strong>{{ number_format($stats['total_units_moved']) }}</strong></span>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-rose-200 bg-rose-50/30 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-rose-700">Rejected Transfers</span>
            <div class="text-2xl font-black font-mono text-rose-700 mt-1">{{ number_format($stats['rejected_count']) }}</div>
            <span class="text-[11px] text-rose-600/80">Declined (zero stock impact)</span>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Approved Ref. Stock Cost</span>
            <div class="text-xl font-black font-mono text-slate-800 mt-1">Rs. {{ number_format($stats['total_ref_value'], 2) }}</div>
            <span class="text-[10px] font-semibold text-sky-700">Audit value only &bull; Non-monetary</span>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white p-4 rounded-3xl border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('transfers.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 text-xs items-end">
            <div class="lg:col-span-3">
                <label class="block font-semibold text-slate-700 mb-1">From Branch (Source)</label>
                <select name="from_branch_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-semibold">
                    <option value="">-- All Source Branches --</option>
                    @foreach($branches as $b)
                    <option value="{{ $b->id }}" {{ request('from_branch_id') == $b->id ? 'selected' : '' }}>{{ $b->name }} ({{ $b->code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-3">
                <label class="block font-semibold text-slate-700 mb-1">To Branch (Destination)</label>
                <select name="to_branch_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-semibold">
                    <option value="">-- All Destination Branches --</option>
                    @foreach($branches as $b)
                    <option value="{{ $b->id }}" {{ request('to_branch_id') == $b->id ? 'selected' : '' }}>{{ $b->name }} ({{ $b->code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="block font-semibold text-slate-700 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-semibold">
                    <option value="">-- All Status --</option>
                    <option value="pending_approval" {{ request('status') === 'pending_approval' ? 'selected' : '' }}>Pending Approval</option>
                    <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Approved / Completed</option>
                    <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                    <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="block font-semibold text-slate-700 mb-1">From Date</label>
                <input type="date" name="start_date" value="{{ request('start_date') }}" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
            </div>
            <div class="lg:col-span-2 flex gap-2">
                <button type="submit" class="flex-1 py-2 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl cursor-pointer">
                    Filter
                </button>
                <a href="{{ route('transfers.index') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Transfers Audit Register Table -->
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-3.5 px-4">Transfer No</th>
                        <th class="py-3.5 px-4">Date</th>
                        <th class="py-3.5 px-4">Route (From &rarr; To Branch)</th>
                        <th class="py-3.5 px-4 text-center">Items / Units</th>
                        <th class="py-3.5 px-4 text-right">Ref. Cost (Audit)</th>
                        <th class="py-3.5 px-4 text-center">Status</th>
                        <th class="py-3.5 px-4">Audit Trail</th>
                        <th class="py-3.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($transfers as $trf)
                    <tr class="hover:bg-slate-50/80 transition-colors">
                        <td class="py-3 px-4 font-mono font-bold text-emerald-700">
                            <a href="{{ route('transfers.show', $trf->id) }}" class="hover:underline">
                                {{ $trf->transfer_number }}
                            </a>
                        </td>
                        <td class="py-3 px-4 font-mono text-slate-600">
                            {{ $trf->transfer_date->format('d M Y') }}
                        </td>
                        <td class="py-3 px-4">
                            <div class="flex items-center gap-1.5 font-bold text-slate-900">
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[11px]">{{ $trf->fromBranch->name ?? 'Branch' }}</span>
                                <i class="fa-solid fa-arrow-right text-emerald-600 text-[10px]"></i>
                                <span class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200 text-[11px]">{{ $trf->toBranch->name ?? 'Branch' }}</span>
                            </div>
                            @if($trf->notes)
                            <div class="text-[10px] text-slate-400 mt-0.5 truncate max-w-xs">{{ $trf->notes }}</div>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-center font-mono">
                            <span class="font-bold text-slate-900">{{ number_format($trf->total_quantity) }}</span>
                            <span class="text-[10px] text-slate-400 block">({{ $trf->total_items }} lines)</span>
                        </td>
                        <td class="py-3 px-4 text-right font-mono text-slate-600">
                            Rs. {{ number_format($trf->reference_cost_value, 2) }}
                            <span class="block text-[9px] text-sky-600 font-sans font-bold uppercase">Non-Monetary</span>
                        </td>
                        <td class="py-3 px-4 text-center">
                            @if($trf->status === 'pending_approval')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">
                                    <i class="fa-solid fa-clock mr-0.5"></i> Pending Approval
                                </span>
                            @elseif($trf->status === 'completed')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                    <i class="fa-solid fa-circle-check mr-0.5"></i> Approved
                                </span>
                            @elseif($trf->status === 'rejected')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200">
                                    <i class="fa-solid fa-circle-xmark mr-0.5"></i> Rejected
                                </span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-300">
                                    {{ ucfirst(str_replace('_', ' ', $trf->status)) }}
                                </span>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-[11px]">
                            <div><span class="text-slate-400">Req:</span> <strong>{{ $trf->creator->name ?? '—' }}</strong></div>
                            @if($trf->approver)
                            <div><span class="text-slate-400">Appr:</span> <strong class="text-emerald-700">{{ $trf->approver->name }}</strong></div>
                            @elseif($trf->rejector)
                            <div><span class="text-slate-400">Rej:</span> <strong class="text-rose-700">{{ $trf->rejector->name }}</strong></div>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-right">
                            <div class="inline-flex items-center gap-1">
                                @if($trf->status === 'pending_approval')
                                    @if(auth()->user()->hasPermission('approve_stock_transfers'))
                                    <form method="POST" action="{{ route('transfers.approve', $trf->id) }}" class="inline"
                                          onsubmit="confirmApproveTransfer(event, '{{ $trf->transfer_number }}', '{{ addslashes($trf->fromBranch->name ?? '') }}', '{{ addslashes($trf->toBranch->name ?? '') }}', {{ $trf->total_quantity }})">
                                        @csrf
                                        <button type="submit" title="Approve & Move Stock"
                                                class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer">
                                            <i class="fa-solid fa-check mr-0.5"></i> Approve
                                        </button>
                                    </form>
                                    @endif

                                    @if(auth()->user()->hasPermission('edit_stock_transfers'))
                                    <a href="{{ route('transfers.edit', $trf->id) }}" title="Edit Pending Transfer"
                                       class="px-2 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-600 text-sky-700 hover:text-white border border-sky-200 text-[11px] font-bold">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    @endif

                                    @if(auth()->user()->hasPermission('reject_stock_transfers'))
                                    <form method="POST" action="{{ route('transfers.reject', $trf->id) }}" class="inline"
                                          onsubmit="confirmRejectTransfer(event, '{{ $trf->transfer_number }}')">
                                        @csrf
                                        <input type="hidden" name="rejection_reason" value="">
                                        <button type="submit" title="Reject Transfer"
                                                class="px-2 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white border border-rose-200 text-[11px] font-bold cursor-pointer">
                                            <i class="fa-solid fa-xmark"></i>
                                        </button>
                                    </form>
                                    @endif
                                @endif

                                <a href="{{ route('transfers.show', $trf->id) }}"
                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold">
                                    <i class="fa-solid fa-eye"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="py-12 text-center text-slate-400">
                            <i class="fa-solid fa-right-left text-4xl mb-2 text-slate-300"></i>
                            <p class="text-sm font-semibold text-slate-600">No inter-branch stock transfers recorded yet</p>
                            <p class="text-xs mt-1">Submit a transfer request to move items between branches with approval tracking.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-slate-200">
            {{ $transfers->withQueryString()->links() }}
        </div>
    </div>

</div>

@push('scripts')
<script>
function confirmApproveTransfer(event, trfNo, fromName, toName, qty) {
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
                        <h3 class="text-lg font-extrabold text-slate-900 leading-tight">Approve Transfer ${trfNo}?</h3>
                    </div>
                </div>

                <div class="flex items-center justify-between gap-2 p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                    <div class="flex-1 text-center">
                        <div class="text-[10px] font-bold uppercase text-slate-400">From Branch</div>
                        <div class="text-xs font-extrabold text-slate-800 mt-0.5">${fromName}</div>
                    </div>
                    <div class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-arrow-right text-xs"></i>
                    </div>
                    <div class="flex-1 text-center">
                        <div class="text-[10px] font-bold uppercase text-sky-600">To Branch</div>
                        <div class="text-xs font-extrabold text-sky-800 mt-0.5">${toName}</div>
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 flex items-center justify-between text-xs">
                    <span class="font-bold text-emerald-800">Total Units to Move (Non-Monetary)</span>
                    <span class="text-base font-black font-mono text-emerald-900">${qty} Units</span>
                </div>

                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900 flex items-start gap-2">
                    <i class="fa-solid fa-shield-check text-amber-600 mt-0.5"></i>
                    <span>Approving will atomically <strong>deduct</strong> stock from <strong>${fromName}</strong> and <strong>credit</strong> it to <strong>${toName}</strong>.</span>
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

function confirmRejectTransfer(event, trfNo) {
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
                        <h3 class="text-base font-extrabold text-slate-900 leading-tight">Reject Transfer ${trfNo}?</h3>
                    </div>
                </div>
                <p class="text-xs text-slate-600">No stock levels will be modified at either branch. Optionally enter a reason below:</p>
            </div>
        `,
        input: 'textarea',
        inputPlaceholder: 'e.g. Incorrect quantities or wrong destination branch...',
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
            const input = form.querySelector('input[name="rejection_reason"]');
            if (input) input.value = result.value || '';
            form.submit();
        }
    });
}
</script>
@endpush
@endsection
