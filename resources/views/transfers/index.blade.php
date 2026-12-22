@extends('layouts.app')

@section('title', 'Inter-Branch Stock Transfers (Internal GRN)')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-sky-100 text-sky-800 border border-sky-300">
                    Internal GRN &bull; Non-Monetary Movement
                </span>
                @if($lockedBranchId)
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                    <i class="fa-solid fa-location-dot mr-1"></i>{{ auth()->user()->activeBranch()?->name }}
                </span>
                @endif
            </div>
            <h1 class="text-2xl font-extrabold font-display text-slate-900 tracking-tight mt-1 flex items-center gap-2">
                <i class="fa-solid fa-right-left text-emerald-600"></i>
                <span>Inter-Branch Stock Transfers (Internal GRN)</span>
            </h1>
            <p class="ui-subheading text-xs text-slate-500 mt-0.5">
                Move items between pharmacy branches with automatic FEFO batch &amp; stock level updates. Recorded as internal stock movement (non-monetary — does not affect sales revenue or supplier payables).
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(auth()->user()->isAdmin())
            <a href="{{ route('staff.index') }}"
               class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold flex items-center gap-1.5">
                <i class="fa-solid fa-code-branch text-sky-600"></i>
                <span>Manage Branches</span>
            </a>
            @endif
            <a href="{{ route('transfers.create') }}"
               class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm flex items-center gap-2">
                <i class="fa-solid fa-plus"></i>
                <span>+ New Branch Stock Transfer</span>
            </a>
        </div>
    </div>

    <!-- Summary KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Total Transfers</span>
            <div class="text-2xl font-black font-mono text-slate-900 mt-1">{{ number_format($stats['total_transfers']) }}</div>
            <span class="text-[11px] text-slate-500">Completed: <strong>{{ $stats['completed_count'] }}</strong></span>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-amber-200 bg-amber-50/30 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700">In Transit (Awaiting Receipt)</span>
            <div class="text-2xl font-black font-mono text-amber-700 mt-1">{{ number_format($stats['in_transit_count']) }}</div>
            <span class="text-[11px] text-amber-700/80">Pending destination Internal GRN</span>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-emerald-200 bg-emerald-50/30 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">Total Units Transferred</span>
            <div class="text-2xl font-black font-mono text-emerald-800 mt-1">{{ number_format($stats['total_units_moved']) }}</div>
            <span class="text-[11px] text-emerald-700/80">Base UOM units moved</span>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Reference Stock Cost (Audit)</span>
            <div class="text-xl font-black font-mono text-slate-800 mt-1">Rs. {{ number_format($stats['total_ref_value'], 2) }}</div>
            <span class="text-[10px] font-semibold text-sky-700">Non-monetary · Rs. 0.00 Revenue/AP</span>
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
                    <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completed</option>
                    <option value="in_transit" {{ request('status') === 'in_transit' ? 'selected' : '' }}>In Transit</option>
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
                        <th class="py-3.5 px-4 text-right">Ref. Cost (Non-Monetary)</th>
                        <th class="py-3.5 px-4 text-center">Status</th>
                        <th class="py-3.5 px-4">Dispatched / Received By</th>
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
                            <span class="block text-[9px] text-sky-600 font-sans font-bold uppercase">Internal · Non-Monetary</span>
                        </td>
                        <td class="py-3 px-4 text-center">
                            @if($trf->status === 'completed')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                    <i class="fa-solid fa-circle-check mr-0.5"></i> Completed
                                </span>
                            @elseif($trf->status === 'in_transit')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">
                                    <i class="fa-solid fa-truck-fast mr-0.5"></i> In Transit
                                </span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200">
                                    Cancelled
                                </span>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-[11px]">
                            <div><span class="text-slate-400">Sent:</span> <strong>{{ $trf->creator->name ?? '—' }}</strong></div>
                            @if($trf->receiver)
                            <div><span class="text-slate-400">Rcvd:</span> <strong class="text-emerald-700">{{ $trf->receiver->name }}</strong></div>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                @if($trf->status === 'in_transit' && (auth()->user()->isAdmin() || (int) auth()->user()->activeBranchId() === (int) $trf->to_branch_id))
                                <form method="POST" action="{{ route('transfers.receive', $trf->id) }}" class="inline">
                                    @csrf
                                    <button type="submit"
                                            class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer">
                                        <i class="fa-solid fa-check mr-0.5"></i> Receive GRN
                                    </button>
                                </form>
                                @endif
                                <a href="{{ route('transfers.show', $trf->id) }}"
                                   class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold">
                                    <i class="fa-solid fa-eye mr-0.5"></i> View
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="py-12 text-center text-slate-400">
                            <i class="fa-solid fa-right-left text-4xl mb-2 text-slate-300"></i>
                            <p class="text-sm font-semibold text-slate-600">No inter-branch stock transfers recorded yet</p>
                            <p class="text-xs mt-1">Create your first Internal GRN transfer to move stock between pharmacy branches.</p>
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
@endsection
