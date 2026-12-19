@extends('layouts.app')

@section('title', 'Item / Dosage Forms Master')

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
     x-data="{
         editModal: false,
         searchForm: '',
         editItem: { id: '', key: '', name: '', default_uom: 'Unit', description: '' },
         openEdit(item) {
             this.editItem = {
                 id: item.id,
                 key: item.key || '',
                 name: item.name || '',
                 default_uom: item.default_uom || 'Unit',
                 description: item.description || ''
             };
             this.editModal = true;
         }
     }">

    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-300">
                    Master Data &bull; Item / Dosage Forms
                </span>
            </div>
            <h1 class="text-2xl font-extrabold font-display text-slate-900 tracking-tight mt-1 flex items-center gap-2">
                <i class="fa-solid fa-capsules text-emerald-600"></i>
                <span>Master Item / Dosage Forms</span>
            </h1>
            <p class="ui-subheading text-xs text-slate-500 mt-1">
                Add, edit, or delete Item / Dosage Forms (e.g. Tablet, Capsule, Syrup, Injection, Plaster, Cosmetic, Baby Care). All existing forms are preserved automatically.
            </p>
        </div>

        <div class="flex items-center gap-2.5">
            <a href="{{ route('master.products.create') }}"
               class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs flex items-center gap-1.5">
                <i class="fa-solid fa-plus"></i>
                <span>+ Add New Item</span>
            </a>
            <a href="{{ route('master.index') }}"
               class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-semibold flex items-center gap-1.5">
                <i class="fa-solid fa-arrow-left"></i>
                <span>Drug Catalog</span>
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- Left Column: Add New Item / Dosage Form (Col 4) -->
        <div class="lg:col-span-4 bg-white rounded-3xl p-5 border border-slate-200/90 shadow-sm h-fit space-y-4">
            <div class="pb-3 border-b border-slate-100">
                <h3 class="font-display font-bold text-sm text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-plus-circle text-emerald-600"></i>
                    <span>Add New Item / Dosage Form</span>
                </h3>
            </div>

            <form method="POST" action="{{ route('master.item-types.store') }}" class="space-y-3.5 text-xs">
                @csrf

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Form Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" required
                           placeholder="e.g. Suppository, Lozenge, Cosmetic, Baby Care"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Default Base UOM (Auto-Selected)</label>
                    <select name="default_uom"
                            class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-semibold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        @foreach($uoms as $u)
                        <option value="{{ $u['name'] }}" {{ ($u['name'] ?? '') === 'Unit' ? 'selected' : '' }}>
                            {{ $u['name'] }}{{ !empty($u['code']) && $u['code'] !== $u['name'] ? ' (' . $u['code'] . ')' : '' }}
                        </option>
                        @endforeach
                    </select>
                    <span class="text-[10px] text-slate-400 mt-0.5 block">Auto-fills Base UOM when adding a new product with this form</span>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Description / Notes</label>
                    <textarea name="description" rows="2"
                              placeholder="Optional description of items under this dosage form..."
                              class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>

                <button type="submit"
                        class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm transition-colors cursor-pointer flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Save Item / Dosage Form</span>
                </button>
            </form>
        </div>

        <!-- Right Column: Master Item / Dosage Forms Table (Col 8) -->
        <div class="lg:col-span-8 bg-white rounded-3xl border border-slate-200/90 shadow-sm overflow-hidden flex flex-col">
            <div class="p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="font-display font-bold text-sm text-slate-900">
                        Active Item / Dosage Forms ({{ count($itemTypes) }})
                    </h3>
                </div>
                <div class="relative w-full sm:w-64">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-2.5"></i>
                    <input type="text" x-model="searchForm" placeholder="Search dosage forms..."
                           class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-4">Item / Dosage Form</th>
                            <th class="py-3 px-4">System Key</th>
                            <th class="py-3 px-4">Default UOM</th>
                            <th class="py-3 px-4 text-center">Products</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                        @forelse($itemTypes as $t)
                        @php
                            $count = (int) ($productCounts[$t['key']] ?? 0);
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition-colors"
                            x-show="!searchForm || '{{ strtolower(addslashes(($t['name'] ?? '') . ' ' . ($t['key'] ?? '') . ' ' . ($t['description'] ?? ''))) }}'.includes(searchForm.toLowerCase())">
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900">{{ $t['name'] }}</div>
                                @if(!empty($t['description']))
                                <div class="text-[11px] text-slate-400 mt-0.5">{{ $t['description'] }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px] text-slate-500">
                                {{ $t['key'] }}
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-mono text-[11px] font-bold">
                                    {{ $t['default_uom'] ?? 'Unit' }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-center font-mono font-bold">
                                <span class="px-2 py-0.5 rounded-full text-[11px] {{ $count > 0 ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-500' }}">
                                    {{ number_format($count) }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button"
                                            @click='openEdit(@json($t))'
                                            class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200 font-bold text-[11px] transition-colors cursor-pointer">
                                        <i class="fa-solid fa-pen-to-square mr-0.5"></i> Edit
                                    </button>

                                    <form method="POST"
                                          action="{{ route('master.item-types.destroy', $t['id']) }}"
                                          class="inline"
                                          onsubmit="confirmDeleteForm(event, '{{ addslashes($t['name']) }}', 'Item / Dosage Form')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white border border-rose-200 font-bold text-[11px] transition-colors cursor-pointer">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="py-10 text-center text-slate-400">
                                No Item / Dosage Forms found. Add one using the form on the left.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div x-show="editModal" x-cloak
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200"
             @click.outside="editModal = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-display font-bold text-base text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-pen-to-square text-emerald-600"></i>
                    <span>Edit Item / Dosage Form</span>
                </h3>
                <button type="button" @click="editModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">&times;</button>
            </div>

            <form method="POST"
                  :action="`{{ url('/master/item-types') }}/${editItem.id}`"
                  class="space-y-3.5 mt-4 text-xs">
                @csrf
                @method('PUT')

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Form Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" x-model="editItem.name" required
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Default Base UOM</label>
                    <select name="default_uom" x-model="editItem.default_uom"
                            class="w-full px-3 py-2 border border-slate-300 rounded-xl font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        @foreach($uoms as $u)
                        <option value="{{ $u['name'] }}">{{ $u['name'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Description / Notes</label>
                    <textarea name="description" rows="2" x-model="editItem.description"
                              class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="editModal = false"
                            class="px-4 py-2 border border-slate-300 rounded-xl text-slate-600 hover:bg-slate-50 font-semibold cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm cursor-pointer">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
