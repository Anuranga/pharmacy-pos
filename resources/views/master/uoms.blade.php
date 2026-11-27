@extends('layouts.app')

@section('title', 'Unit of Measurements (UOM) Master')

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
     x-data="{
         editUomModal: false,
         filterGroup: '',
         searchUom: '',
         editUom: { id: '', name: '', code: '', group: 'Surgical & Length', description: '' },
         openEditUom(uom) {
             this.editUom = {
                 id: uom.id,
                 name: uom.name || '',
                 code: uom.code || '',
                 group: uom.group || 'General',
                 description: uom.description || ''
             };
             this.editUomModal = true;
         }
     }">

    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-300">
                    Master Data &bull; Units of Measurement
                </span>
            </div>
            <h1 class="text-2xl font-extrabold font-display text-slate-900 tracking-tight mt-1 flex items-center gap-2">
                <i class="fa-solid fa-ruler-combined text-emerald-600"></i>
                <span>Master Unit of Measurements (UOM)</span>
            </h1>
            <p class="ui-subheading text-xs text-slate-500 mt-1">
                Create and manage custom Units of Measurement (e.g., Meter for Plasters, Roll, Tablet, Bottle, Vial, Piece) used when adding items, receiving GRNs, and billing at POS.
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

        <!-- Left Column: Create New UOM Card (Col 4) -->
        <div class="lg:col-span-4 bg-white rounded-3xl p-5 border border-slate-200/90 shadow-sm h-fit space-y-4">
            <div class="pb-3 border-b border-slate-100">
                <h3 class="font-display font-bold text-sm text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-plus-circle text-emerald-600"></i>
                    <span>Create New Unit of Measure (UOM)</span>
                </h3>
            </div>

            <form method="POST" action="{{ route('master.uoms.store') }}" class="space-y-3.5 text-xs">
                @csrf

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">UOM Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" required
                           placeholder="e.g. Meter, Roll, Tablet, Sachet, Sheet"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-bold text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <span class="text-[10px] text-slate-400 mt-0.5 block">Displayed on POS buttons, GRN lines, and receipts</span>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Short Code / Symbol</label>
                    <input type="text" name="code"
                           placeholder="e.g. m, roll, tab, btl, cm"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">UOM Category / Group</label>
                    <select name="group"
                            class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-semibold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <option value="Surgical & Length">Surgical & Length (Meter, Roll, Plaster, etc.)</option>
                        <option value="Solid Dosage">Solid Dosage (Tablet, Capsule, Sachet, etc.)</option>
                        <option value="Liquid & Topical">Liquid & Topical (Bottle, ml, Tube, Gram, etc.)</option>
                        <option value="Injectable & Respiratory">Injectable & Respiratory (Vial, Ampoule, Inhaler)</option>
                        <option value="Packaging & General">Packaging & General (Pack, Box, Strip, Piece)</option>
                    </select>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Usage Notes / Description</label>
                    <textarea name="description" rows="2"
                              placeholder="e.g. Used for surgical plasters and bandages sold by meter..."
                              class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>

                <button type="submit"
                        class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm transition-colors cursor-pointer flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Save Unit of Measurement</span>
                </button>
            </form>

            <!-- Example Tip Card for Plaster / Meters -->
            <div class="p-3.5 rounded-2xl bg-sky-50/80 border border-sky-200 text-[11px] text-sky-900 space-y-1">
                <div class="font-bold flex items-center gap-1.5 text-sky-800">
                    <i class="fa-solid fa-circle-info text-sky-600"></i>
                    <span>How to Setup Plaster Bought/Sold in Meters:</span>
                </div>
                <p class="text-sky-800/90 leading-relaxed">
                    1. Select <strong>Meter</strong> as the item's <strong>Base UOM</strong>.<br>
                    2. If you buy 1 Roll = 5 Meters, set <strong>Units per Pack = 5</strong> (or enter directly in Meters in GRN).<br>
                    3. At POS & GRN you can transact per <strong>1 Meter</strong> or per <strong>Pack/Roll of 5 Meters</strong>!
                </p>
            </div>
        </div>

        <!-- Right Column: Registered UOM Catalog List (Col 8) -->
        <div class="lg:col-span-8 bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="p-4 border-b border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <span class="font-bold text-xs uppercase tracking-wider text-slate-700">
                        Registered Units of Measurement ({{ count($uoms) }})
                    </span>
                </div>

                <!-- Quick Filter by UOM Name or Group -->
                <div class="flex items-center gap-2 text-xs">
                    <input type="text" x-model="searchUom" placeholder="Filter UOM (e.g. Meter)..."
                           class="px-3 py-1.5 bg-white border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <select x-model="filterGroup"
                            class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700">
                        <option value="">All Groups</option>
                        <option value="Surgical & Length">Surgical & Length</option>
                        <option value="Solid Dosage">Solid Dosage</option>
                        <option value="Liquid & Topical">Liquid & Topical</option>
                        <option value="Injectable & Respiratory">Injectable & Respiratory</option>
                        <option value="Packaging & General">Packaging & General</option>
                    </select>
                </div>
            </div>

            <div class="divide-y divide-slate-100 max-h-[680px] overflow-y-auto">
                @foreach($uoms as $uom)
                @php
                    $uomName = $uom['name'];
                    $uomCode = $uom['code'] ?? '';
                    $uomGroup = $uom['group'] ?? 'General';
                    $uomDesc = $uom['description'] ?? '';
                    $usedCount = (int) ($productCounts[$uomName] ?? 0);
                    $groupBadge = match($uomGroup) {
                        'Surgical & Length' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                        'Solid Dosage' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'Liquid & Topical' => 'bg-sky-50 text-sky-700 border-sky-200',
                        'Injectable & Respiratory' => 'bg-purple-50 text-purple-700 border-purple-200',
                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                    };
                @endphp
                <div class="p-4 flex items-center justify-between hover:bg-slate-50 transition-colors gap-3"
                     x-show="(!filterGroup || filterGroup === '{{ addslashes($uomGroup) }}') && (!searchUom || '{{ strtolower(addslashes($uomName . ' ' . $uomCode . ' ' . $uomGroup)) }}'.includes(searchUom.toLowerCase()))">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h4 class="font-bold text-sm text-slate-900">{{ $uomName }}</h4>
                            @if($uomCode)
                            <span class="text-[11px] font-mono font-bold px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 border border-slate-200">
                                {{ $uomCode }}
                            </span>
                            @endif
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border {{ $groupBadge }}">
                                {{ $uomGroup }}
                            </span>
                        </div>
                        @if($uomDesc)
                        <p class="text-xs text-slate-500 mt-1">{{ $uomDesc }}</p>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-xs font-semibold px-2.5 py-1 rounded-full {{ $usedCount > 0 ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-500' }}">
                            {{ $usedCount }} items
                        </span>

                        <button type="button"
                                @click="openEditUom({{ json_encode($uom) }})"
                                class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-emerald-600 text-slate-700 hover:text-white transition-colors text-xs font-semibold cursor-pointer inline-flex items-center gap-1"
                                title="Edit UOM">
                            <i class="fa-solid fa-pen-to-square text-[11px]"></i>
                            <span>Edit</span>
                        </button>

                        <form method="POST" action="{{ route('master.uoms.destroy', $uom['id']) }}" class="inline"
                              onsubmit="confirmDeleteForm(event, '{{ addslashes($uomName) }}', 'Unit of Measurement')">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition-colors text-xs font-semibold cursor-pointer inline-flex items-center gap-1"
                                    title="Delete UOM">
                                <i class="fa-solid fa-trash-can text-[11px]"></i>
                                <span>Delete</span>
                            </button>
                        </form>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

    </div>

    <!-- MODAL: Edit Unit of Measurement -->
    <div x-show="editUomModal" x-cloak
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200"
             @click.outside="editUomModal = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-display font-bold text-base text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-ruler-combined text-emerald-600"></i>
                    <span>Edit Unit of Measurement (UOM)</span>
                </h3>
                <button type="button" @click="editUomModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">&times;</button>
            </div>

            <form method="POST" :action="'/master/uoms/' + editUom.id" class="space-y-3.5 mt-4 text-xs">
                @csrf
                @method('PUT')

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">UOM Name *</label>
                    <input type="text" name="name" x-model="editUom.name" required
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <span class="text-[10px] text-slate-400 mt-0.5 block">Renaming this UOM automatically updates items using it.</span>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Short Code / Symbol</label>
                    <input type="text" name="code" x-model="editUom.code"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl font-mono focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">UOM Category / Group</label>
                    <select name="group" x-model="editUom.group"
                            class="w-full px-3 py-2 border border-slate-300 rounded-xl font-semibold focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <option value="Surgical & Length">Surgical & Length (Meter, Roll, Plaster, etc.)</option>
                        <option value="Solid Dosage">Solid Dosage (Tablet, Capsule, Sachet, etc.)</option>
                        <option value="Liquid & Topical">Liquid & Topical (Bottle, ml, Tube, Gram, etc.)</option>
                        <option value="Injectable & Respiratory">Injectable & Respiratory (Vial, Ampoule, Inhaler)</option>
                        <option value="Packaging & General">Packaging & General (Pack, Box, Strip, Piece)</option>
                        <option value="Custom / General">Custom / General</option>
                    </select>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Description</label>
                    <textarea name="description" rows="2" x-model="editUom.description"
                              class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="editUomModal = false"
                            class="px-4 py-2 border border-slate-300 rounded-xl text-slate-600 hover:bg-slate-50 font-semibold cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm cursor-pointer">
                        Save UOM Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
