@php
    $currentSortBy = request('sort_by', $defaultSort ?? '');
    $currentSortDir = strtolower((string) request('sort_dir', $defaultDir ?? 'asc')) === 'desc' ? 'desc' : 'asc';
    $nextDir = $currentSortDir === 'asc' ? 'desc' : 'asc';
    $uid = 'reportSort_' . substr(md5(json_encode($options ?? []) . ($defaultSort ?? '')), 0, 8);
@endphp

<div class="no-print inline-flex items-center gap-1.5 bg-white border border-slate-200 rounded-xl px-2.5 py-1.5 shadow-2xs text-xs">
    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 flex items-center gap-1 shrink-0">
        <i class="fa-solid fa-arrow-down-short-wide text-emerald-600"></i>
        <span>Order:</span>
    </span>

    <select id="{{ $uid }}_field"
            onchange="applyReportSort('{{ $uid }}', this.value, '{{ $currentSortDir }}')"
            class="bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-lg px-2 py-1 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 cursor-pointer">
        @foreach($options as $key => $label)
        <option value="{{ $key }}" {{ $currentSortBy === $key ? 'selected' : '' }}>{{ $label }}</option>
        @endforeach
    </select>

    <button type="button"
            onclick="applyReportSort('{{ $uid }}', document.getElementById('{{ $uid }}_field').value, '{{ $nextDir }}')"
            title="{{ $currentSortDir === 'asc' ? 'Currently Ascending (A→Z / Oldest→Newest). Click for Descending.' : 'Currently Descending (Z→A / Newest→Oldest). Click for Ascending.' }}"
            class="px-2.5 py-1 rounded-lg border font-bold text-[11px] flex items-center gap-1 transition-all cursor-pointer shrink-0 {{ $currentSortDir === 'asc' ? 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border-emerald-200' : 'bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border-indigo-200' }}">
        @if($currentSortDir === 'asc')
        <i class="fa-solid fa-arrow-up-a-z"></i>
        <span>Asc</span>
        @else
        <i class="fa-solid fa-arrow-down-z-a"></i>
        <span>Desc</span>
        @endif
    </button>
</div>

@once
@push('scripts')
<script>
    function applyReportSort(uid, sortBy, sortDir) {
        if (typeof window.showPageLoader === 'function') {
            window.showPageLoader('Ordering Report...', 'Reordering records by ' + sortBy.replace(/_/g, ' ') + ' (' + sortDir.toUpperCase() + ')');
        }
        const url = new URL(window.location.href);
        url.searchParams.set('sort_by', sortBy);
        url.searchParams.set('sort_dir', sortDir);
        ['page', 'sales_page', 'grn_page', 'payment_page'].forEach(p => url.searchParams.delete(p));
        window.location.href = url.toString();
    }
</script>
@endpush
@endonce
