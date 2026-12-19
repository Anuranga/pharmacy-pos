@extends('layouts.app')

@section('title', 'Add New Medication - Master Catalog')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    
    <div class="flex items-center justify-between">
        <a href="{{ route('master.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 flex items-center gap-1.5">
            <i class="fa-solid fa-arrow-left"></i> Back to Drug Catalog
        </a>
    </div>

    <div class="bg-white rounded-3xl p-6 md:p-8 border border-slate-200/90 shadow-sm">
        
        <div class="mb-6 pb-4 border-b border-slate-100">
            <h1 class="text-2xl font-extrabold font-display text-slate-900 tracking-tight flex items-center gap-2">
                <i class="fa-solid fa-plus-circle text-emerald-600"></i>
                <span>Register New Medication into Master Catalog</span>
            </h1>
            <p class="ui-subheading text-xs text-slate-500 mt-1">Specify scientific composition, therapeutic classification, barcode SKU, and reorder triggers.</p>
        </div>

        <form method="POST" action="{{ route('master.products.store') }}" class="space-y-4 text-xs">
            @csrf

            <!-- Row 1: Auto-Generated SKU (Readonly), Barcode & Timestamp -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider">SKU Code (Auto-Generated)</label>
                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-200 text-slate-600 uppercase tracking-wider">
                            <i class="fa-solid fa-lock mr-0.5"></i> Read-Only
                        </span>
                    </div>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <i class="fa-solid fa-hashtag text-xs"></i>
                        </div>
                        <input type="text" value="{{ $nextSku ?? 'AUTO' }}" readonly tabindex="-1"
                               class="w-full pl-8 pr-3 py-2 bg-slate-100 border border-slate-200 rounded-xl font-mono text-sm font-bold text-slate-600 cursor-not-allowed select-all">
                    </div>
                    <span class="text-[10px] text-slate-400 mt-0.5 block">Permanent unique system SKU assigned automatically</span>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Barcode (Scanner Code)</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <i class="fa-solid fa-barcode text-sm"></i>
                        </div>
                        <input type="text" name="barcode_sku" value="{{ old('barcode_sku') }}" placeholder="Scan or type barcode (optional)"
                               class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    </div>
                    <span class="text-[10px] text-slate-400 mt-0.5 block">Manufacturer / box barcode for POS scanning</span>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider">Created Timestamp</label>
                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-200 text-slate-600 uppercase tracking-wider">
                            <i class="fa-solid fa-clock mr-0.5"></i> System
                        </span>
                    </div>
                    <input type="text" value="{{ now()->format('d M Y, h:i A') }}" readonly tabindex="-1"
                           class="w-full px-3 py-2 bg-slate-100 border border-slate-200 rounded-xl font-mono text-xs font-semibold text-slate-600 cursor-not-allowed">
                    <span class="text-[10px] text-slate-400 mt-0.5 block">Recorded automatically upon saving (non-editable)</span>
                </div>
            </div>

            <!-- Row 2: Brand Name -->
            <div>
                <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Brand Name (Commercial Name) *</label>
                <input type="text" name="brand_name" value="{{ old('brand_name') }}" required placeholder="e.g. Augmentin 625mg"
                       class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-sm font-semibold focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Generic Name (Chemical Salt Composition)</label>
                    <input type="text" name="generic_name" value="{{ old('generic_name') }}" placeholder="e.g. Amoxicillin + Clavulanic Acid"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Dosage Strength</label>
                    <input type="text" name="dosage_strength" value="{{ old('dosage_strength') }}" placeholder="e.g. 625 mg or 100 mcg/dose"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
            </div>

            @php
                $uoms = $uoms ?? \App\Models\TenantRolePermission::getMasterUomsForTenant(auth()->user()->tenant_id ?? null);
                $groupedUoms = collect($uoms)->groupBy(fn($u) => $u['group'] ?? 'General');
                $itemTypes = $itemTypes ?? \App\Models\TenantRolePermission::getMasterItemTypesForTenant(auth()->user()->tenant_id ?? null);
                $itemTypeDefaultUomMap = collect($itemTypes)->pluck('default_uom', 'key')->all();
            @endphp
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4"
                 x-data="{
                     itemType: '{{ old('item_type', $itemTypes[0]['key'] ?? 'tablet') }}',
                     customTypeMode: false,
                     customTypeValue: '',
                     selectedUom: '{{ old('base_uom', 'Tablet') }}',
                     customUomMode: false,
                     customUomValue: '',
                     defaultUomMap: @js($itemTypeDefaultUomMap),
                     onTypeChange() {
                         if (this.defaultUomMap[this.itemType] && !this.customUomMode) {
                             this.selectedUom = this.defaultUomMap[this.itemType];
                         }
                     }
                 }">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider">Therapeutic Category</label>
                        <a href="{{ route('master.categories') }}" class="text-[10px] font-bold text-emerald-600 hover:underline">+ Categories</a>
                    </div>
                    <select name="category_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <option value="">-- Select Category --</option>
                        @foreach($categories as $c)
                        <option value="{{ $c->id }}" {{ old('category_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider">Item / Dosage Form *</label>
                        <a href="{{ route('master.item-types') }}" class="text-[10px] font-bold text-emerald-600 hover:underline">
                            <i class="fa-solid fa-capsules mr-0.5"></i> + Manage Forms
                        </a>
                    </div>

                    <template x-if="!customTypeMode">
                        <div class="flex gap-1.5">
                            <select name="item_type" x-model="itemType" @change="onTypeChange()" required
                                    class="flex-1 px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500 font-semibold">
                                @foreach($itemTypes as $t)
                                <option value="{{ $t['key'] }}">{{ $t['name'] }}</option>
                                @endforeach
                            </select>
                            <button type="button"
                                    @click="customTypeMode = true; customTypeValue = ''"
                                    title="Type a new custom Item / Dosage Form"
                                    class="px-2.5 py-2 rounded-xl bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-700 border border-slate-300 font-bold text-xs cursor-pointer shrink-0">
                                + New
                            </button>
                        </div>
                    </template>

                    <template x-if="customTypeMode">
                        <div class="flex gap-1.5">
                            <input type="text" name="item_type" x-model="customTypeValue" required
                                   placeholder="Type new form (e.g. Lozenge, Cosmetic)..."
                                   class="flex-1 px-3 py-2 bg-white border border-emerald-400 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500 font-semibold text-slate-900">
                            <button type="button"
                                    @click="customTypeMode = false"
                                    class="px-2.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 border border-slate-300 font-semibold text-xs cursor-pointer shrink-0">
                                List
                            </button>
                        </div>
                    </template>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider">Base UOM (Unit of Measure) *</label>
                        <a href="{{ route('master.uoms') }}" class="text-[10px] font-bold text-emerald-600 hover:underline">
                            <i class="fa-solid fa-ruler-combined mr-0.5"></i> + Manage UOMs
                        </a>
                    </div>

                    <template x-if="!customUomMode">
                        <div class="flex gap-1.5">
                            <select name="base_uom" x-model="selectedUom" required
                                    class="flex-1 px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500 font-bold text-slate-900">
                                @foreach($groupedUoms as $groupName => $groupItems)
                                <optgroup label="{{ $groupName }}">
                                    @foreach($groupItems as $u)
                                    <option value="{{ $u['name'] }}">{{ $u['name'] }}{{ !empty($u['code']) && $u['code'] !== $u['name'] ? ' (' . $u['code'] . ')' : '' }}</option>
                                    @endforeach
                                </optgroup>
                                @endforeach
                            </select>
                            <button type="button"
                                    @click="customUomMode = true; customUomValue = ''"
                                    title="Type a new custom Unit of Measure"
                                    class="px-2.5 py-2 rounded-xl bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-700 border border-slate-300 font-bold text-xs cursor-pointer shrink-0">
                                + New
                            </button>
                        </div>
                    </template>

                    <template x-if="customUomMode">
                        <div class="flex gap-1.5">
                            <input type="text" name="base_uom" x-model="customUomValue" required
                                   placeholder="Type new UOM (e.g. Meter, Roll)..."
                                   class="flex-1 px-3 py-2 bg-white border border-emerald-400 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500 font-bold text-slate-900">
                            <button type="button"
                                    @click="customUomMode = false"
                                    class="px-2.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 border border-slate-300 font-semibold text-xs cursor-pointer shrink-0">
                                List
                            </button>
                        </div>
                    </template>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 p-4 bg-slate-50 rounded-2xl border border-slate-200">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Units per Pack</label>
                    <input type="number" min="1" name="units_per_pack" value="{{ old('units_per_pack', 1) }}" required class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Reorder Min Level</label>
                    <input type="number" min="0" name="reorder_min" value="{{ old('reorder_min', 10) }}" required class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Unit Cost Price (Rs.) *</label>
                    <input type="number" step="0.01" min="0" name="unit_cost_price" value="{{ old('unit_cost_price', '0.00') }}" required class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Unit Retail Price (Rs.) *</label>
                    <input type="number" step="0.01" min="0" name="unit_retail_price" value="{{ old('unit_retail_price', '0.00') }}" required class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg font-mono font-bold text-emerald-700">
                </div>
            </div>

            <div class="flex items-center space-x-6 p-2">
                <label class="flex items-center space-x-2 cursor-pointer font-medium text-slate-700">
                    <input type="checkbox" name="requires_prescription" value="1" {{ old('requires_prescription') ? 'checked' : '' }} class="rounded text-emerald-600">
                    <span>Requires Doctor's Prescription (Rx)</span>
                </label>
                <label class="flex items-center space-x-2 cursor-pointer font-medium text-slate-700">
                    <input type="checkbox" name="is_controlled" value="1" {{ old('is_controlled') ? 'checked' : '' }} class="rounded text-purple-600">
                    <span>Controlled Dangerous Drug (Form D / Narcotic)</span>
                </label>
            </div>

            <div class="flex justify-end gap-3 pt-4 border-t border-slate-100">
                <a href="{{ route('master.index') }}" class="px-4 py-2 border border-slate-300 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold">Cancel</a>
                <button type="submit" class="px-6 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-md transition-all">
                    Save Drug to Catalog
                </button>
            </div>
        </form>

    </div>

</div>
@endsection
