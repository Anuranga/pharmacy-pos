@extends('layouts.app')

@section('title', 'Therapeutic Categories')

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
     x-data="{
         editCategoryModal: false,
         editCategory: { id: '', name: '', code: '', description: '' },
         openEditCategory(cat) {
             this.editCategory = {
                 id: cat.id,
                 name: cat.name || '',
                 code: cat.code || '',
                 description: cat.description || ''
             };
             this.editCategoryModal = true;
         }
     }">
    
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-extrabold font-display text-slate-900 tracking-tight flex items-center gap-2">
                <i class="fa-solid fa-tags text-emerald-600"></i>
                <span>Therapeutic Categories</span>
            </h1>
            <p class="ui-subheading text-xs text-slate-500 mt-1">Classify medications by pharmacological category (Antibiotics, Analgesics, Antihistamines, etc.).</p>
        </div>

        <a href="{{ route('master.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 flex items-center gap-1.5">
            <i class="fa-solid fa-arrow-left"></i> Back to Drug Catalog
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        
        <!-- Add Category Form (Col 4) -->
        <div class="lg:col-span-4 bg-white rounded-3xl p-5 border border-slate-200/90 shadow-sm h-fit">
            <h3 class="font-display font-bold text-sm text-slate-900 mb-3 flex items-center gap-2">
                <i class="fa-solid fa-plus-circle text-emerald-600"></i>
                <span>Add Category</span>
            </h3>

            <form method="POST" action="{{ route('master.categories.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Category Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Antihypertensives" class="w-full px-3 py-2 border rounded-xl">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Code / Abbreviation</label>
                    <input type="text" name="code" placeholder="e.g. HYPR" class="w-full px-3 py-2 border rounded-xl font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Description</label>
                    <textarea name="description" rows="3" placeholder="Category notes..." class="w-full px-3 py-2 border rounded-xl"></textarea>
                </div>
                <button type="submit" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm transition-colors cursor-pointer">
                    Save Category
                </button>
            </form>
        </div>

        <!-- Categories List (Col 8) -->
        <div class="lg:col-span-8 bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="p-4 border-b border-slate-200 bg-slate-50 font-bold text-xs uppercase tracking-wider text-slate-600 flex items-center justify-between">
                <span>Registered Categories ({{ $categories->count() }})</span>
                <span class="text-[11px] font-normal text-slate-500">Scoped to {{ auth()->user()->tenant->name ?? 'your pharmacy' }}</span>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($categories as $cat)
                <div class="p-4 flex items-center justify-between hover:bg-slate-50 transition-colors gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <h4 class="font-bold text-sm text-slate-900">{{ $cat->name }}</h4>
                            @if($cat->code)
                            <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">{{ $cat->code }}</span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $cat->description ?: 'No description provided.' }}</p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200">
                            {{ $cat->products_count }} products
                        </span>
                        <a href="{{ route('master.index', ['category_id' => $cat->id]) }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 px-1.5">
                            View Drugs &rarr;
                        </a>
                        @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('manage_master_data'))
                        <button type="button"
                                @click="openEditCategory({{ json_encode(['id' => $cat->id, 'name' => $cat->name, 'code' => $cat->code, 'description' => $cat->description]) }})"
                                class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-emerald-600 text-slate-700 hover:text-white transition-colors text-xs font-semibold cursor-pointer inline-flex items-center gap-1"
                                title="Edit Category">
                            <i class="fa-solid fa-pen-to-square text-[11px]"></i>
                            <span>Edit</span>
                        </button>
                        <form method="POST" action="{{ route('master.categories.destroy', $cat->id) }}" class="inline"
                              onsubmit="confirmDeleteForm(event, '{{ addslashes($cat->name) }}', 'Therapeutic Category')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition-colors text-xs font-semibold cursor-pointer inline-flex items-center gap-1" title="Delete Category">
                                <i class="fa-solid fa-trash-can text-[11px]"></i>
                                <span>Delete</span>
                            </button>
                        </form>
                        @endif
                    </div>
                </div>
                @empty
                <div class="p-8 text-center text-xs text-slate-400">
                    No therapeutic categories registered yet. Add your first category on the left.
                </div>
                @endforelse
            </div>
        </div>

    </div>

    <!-- MODAL: Edit Therapeutic Category -->
    <div x-show="editCategoryModal" x-cloak
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200"
             @click.outside="editCategoryModal = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-display font-bold text-base text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-pen-to-square text-emerald-600"></i>
                    <span>Edit Therapeutic Category</span>
                </h3>
                <button type="button" @click="editCategoryModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">&times;</button>
            </div>

            <form method="POST" :action="'/master/categories/' + editCategory.id" class="space-y-3.5 mt-4 text-xs">
                @csrf
                @method('PUT')

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Category Name *</label>
                    <input type="text" name="name" x-model="editCategory.name" required
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl font-semibold focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Code / Abbreviation</label>
                    <input type="text" name="code" x-model="editCategory.code"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl font-mono focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Description</label>
                    <textarea name="description" rows="3" x-model="editCategory.description"
                              class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="editCategoryModal = false"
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
