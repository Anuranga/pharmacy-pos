<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockAdjustment;
use App\Models\TenantRolePermission;
use App\Services\StockAdjustmentService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MasterDataController extends Controller
{
    protected StockAdjustmentService $adjustmentService;

    public function __construct(StockAdjustmentService $adjustmentService)
    {
        $this->adjustmentService = $adjustmentService;
    }

    /**
     * Master Data Hub & Product Catalog.
     */
    public function index(Request $request)
    {
        $query = Product::with(['category', 'batches'])->latest();

        if ($request->filled('search')) {
            $term = $request->search;
            $query->search($term);
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('item_type')) {
            $query->where('item_type', $request->item_type);
        }

        if ($request->boolean('low_stock')) {
            $query->lowStock();
        }

        $products = $query->paginate(20);
        $categories = Category::all();
        $tenantId = Auth::user()?->tenant_id;
        $uoms = TenantRolePermission::getMasterUomsForTenant($tenantId);
        $itemTypes = TenantRolePermission::getMasterItemTypesForTenant($tenantId);
        $totalProducts = Product::count();
        $totalBatches = ProductBatch::count();

        return view('master.index', compact('products', 'categories', 'uoms', 'itemTypes', 'totalProducts', 'totalBatches'));
    }

    /**
     * Show Product creation form.
     */
    public function createProduct()
    {
        $tenantId = Auth::user()?->tenant_id;
        $categories = Category::all();
        $uoms = TenantRolePermission::getMasterUomsForTenant($tenantId);
        $itemTypes = TenantRolePermission::getMasterItemTypesForTenant($tenantId);
        $nextSku = Product::generateUniqueSku($tenantId);
        return view('master.product_create', compact('categories', 'uoms', 'itemTypes', 'nextSku'));
    }

    /**
     * Store new drug in catalog.
     */
    public function storeProduct(Request $request)
    {
        $tenantId = Auth::user()?->tenant_id;
        $rawBarcode = trim((string) $request->input('barcode_sku', ''));
        $request->merge(['barcode_sku' => $rawBarcode === '' ? null : $rawBarcode]);

        $validated = $request->validate([
            'barcode_sku' => [
                'nullable',
                'string',
                'max:100',
                \Illuminate\Validation\Rule::unique('products', 'barcode_sku')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'brand_name' => 'required|string|max:150',
            'generic_name' => 'nullable|string|max:150',
            'dosage_strength' => 'nullable|string|max:50',
            'item_type' => 'required|string|max:50',
            'category_id' => [
                'nullable',
                \Illuminate\Validation\Rule::exists('categories', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'base_uom' => 'required|string|max:30',
            'units_per_pack' => 'nullable|integer|min:1',
            'reorder_min' => 'nullable|integer|min:0',
            'reorder_max' => 'nullable|integer|min:0',
            'unit_cost_price' => 'required|numeric|min:0',
            'unit_retail_price' => 'required|numeric|min:0',
            'requires_prescription' => 'nullable|boolean',
            'is_controlled' => 'nullable|boolean',
        ]);

        $validated['units_per_pack'] = max(1, (int) ($validated['units_per_pack'] ?? 1));
        $validated['reorder_min'] = (int) ($validated['reorder_min'] ?? 10);
        $validated['reorder_max'] = (int) ($validated['reorder_max'] ?? 100);
        $validated['requires_prescription'] = $request->boolean('requires_prescription');
        $validated['is_controlled'] = $request->boolean('is_controlled');
        $validated['base_uom'] = trim($validated['base_uom']);

        TenantRolePermission::ensureUomExistsForTenant($tenantId, $validated['base_uom']);
        $validated['item_type'] = TenantRolePermission::ensureItemTypeExistsForTenant($tenantId, $validated['item_type'], $validated['base_uom']);

        // Always generate a unique immutable SKU server-side
        $validated['sku'] = Product::generateUniqueSku($tenantId);

        $product = Product::create($validated);

        return redirect()->route('master.products.show', $product->id)
            ->with('success', "Drug '{$product->brand_name}' created successfully.");
    }

    /**
     * View drug details, active batches, and audit adjustments.
     */
    public function showProduct(Product $product)
    {
        $product->load(['category', 'batches.supplier', 'stockAdjustments.adjuster', 'saleItems' => function ($q) {
            $q->latest()->limit(10);
        }]);

        $categories = Category::all();

        return view('master.product_show', compact('product', 'categories'));
    }

    /**
     * Show Product edit form.
     */
    public function editProduct(Product $product)
    {
        // Safety fallback: if an existing legacy item somehow lacks an SKU, generate and persist one without altering timestamps
        if (empty($product->sku)) {
            $product->sku = Product::generateUniqueSku($product->tenant_id);
            $product->timestamps = false;
            $product->save();
            $product->timestamps = true;
        }

        $tenantId = Auth::user()?->tenant_id;
        $categories = Category::all();
        $uoms = TenantRolePermission::getMasterUomsForTenant($tenantId);
        $itemTypes = TenantRolePermission::getMasterItemTypesForTenant($tenantId);
        return view('master.product_edit', compact('product', 'categories', 'uoms', 'itemTypes'));
    }

    /**
     * Update product details.
     */
    public function updateProduct(Request $request, Product $product)
    {
        $tenantId = Auth::user()?->tenant_id;
        $rawBarcode = trim((string) $request->input('barcode_sku', ''));
        $request->merge(['barcode_sku' => $rawBarcode === '' ? null : $rawBarcode]);

        $validated = $request->validate([
            'barcode_sku' => [
                'nullable',
                'string',
                'max:100',
                \Illuminate\Validation\Rule::unique('products', 'barcode_sku')->ignore($product->id)->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'brand_name' => 'required|string|max:150',
            'generic_name' => 'nullable|string|max:150',
            'dosage_strength' => 'nullable|string|max:50',
            'item_type' => 'required|string|max:50',
            'category_id' => [
                'nullable',
                \Illuminate\Validation\Rule::exists('categories', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'base_uom' => 'required|string|max:30',
            'units_per_pack' => 'nullable|integer|min:1',
            'reorder_min' => 'nullable|integer|min:0',
            'reorder_max' => 'nullable|integer|min:0',
            'unit_cost_price' => 'required|numeric|min:0',
            'unit_retail_price' => 'required|numeric|min:0',
            'requires_prescription' => 'nullable|boolean',
            'is_controlled' => 'nullable|boolean',
        ]);

        $validated['units_per_pack'] = max(1, (int) ($validated['units_per_pack'] ?? $product->units_per_pack ?? 1));
        $validated['reorder_min'] = (int) ($validated['reorder_min'] ?? $product->reorder_min ?? 10);
        $validated['reorder_max'] = (int) ($validated['reorder_max'] ?? $product->reorder_max ?? 100);
        $validated['requires_prescription'] = $request->boolean('requires_prescription');
        $validated['is_controlled'] = $request->boolean('is_controlled');
        $validated['base_uom'] = trim($validated['base_uom']);

        TenantRolePermission::ensureUomExistsForTenant($tenantId, $validated['base_uom']);
        $validated['item_type'] = TenantRolePermission::ensureItemTypeExistsForTenant($tenantId, $validated['item_type'], $validated['base_uom']);

        $oldRetailPrice = (float) $product->unit_retail_price;
        $product->update($validated);

        // Update all batches if requested, or update batches sharing the old master price (or when only 1 batch exists)
        if ($request->boolean('apply_price_to_all_batches') || $product->batches()->count() <= 1) {
            $product->batches()->update([
                'selling_price' => $validated['unit_retail_price'],
            ]);
        } elseif (abs($oldRetailPrice - (float) $validated['unit_retail_price']) >= 0.005) {
            $product->batches()
                ->where('selling_price', $oldRetailPrice)
                ->update([
                    'selling_price' => $validated['unit_retail_price'],
                ]);
        }

        return redirect()->route('master.products.show', $product->id)
            ->with('success', "Medication '{$product->brand_name}' updated successfully.");
    }

    /**
     * Delete product (soft delete).
     */
    public function destroyProduct(Product $product)
    {
        $name = $product->brand_name;
        $product->delete();

        return redirect()->route('master.index')->with('success', "Product '{$name}' archived.");
    }

    /**
     * Categories CRUD.
     */
    public function categories()
    {
        $categories = Category::withCount('products')->get();
        return view('master.categories', compact('categories'));
    }

    public function storeCategory(Request $request)
    {
        $tenantId = Auth::user()?->tenant_id;
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                \Illuminate\Validation\Rule::unique('categories', 'name')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'code' => 'nullable|string|max:20',
            'description' => 'nullable|string',
        ]);

        Category::create($validated);

        return back()->with('success', 'Category added successfully.');
    }

    public function updateCategory(Request $request, Category $category)
    {
        $tenantId = Auth::user()?->tenant_id;
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                \Illuminate\Validation\Rule::unique('categories', 'name')->ignore($category->id)->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'code' => 'nullable|string|max:20',
            'description' => 'nullable|string',
        ]);

        $category->update($validated);

        return back()->with('success', 'Category updated successfully.');
    }

    public function destroyCategory(Category $category)
    {
        $name = $category->name;
        Product::where('category_id', $category->id)->update(['category_id' => null]);
        $category->delete();

        return back()->with('success', "Therapeutic Category '{$name}' deleted successfully.");
    }

    /**
     * Master Unit of Measurements (UOM) CRUD.
     */
    public function uoms()
    {
        $tenantId = Auth::user()?->tenant_id;
        $uoms = TenantRolePermission::getMasterUomsForTenant($tenantId);

        $productCounts = Product::selectRaw('base_uom, COUNT(*) as total')
            ->groupBy('base_uom')
            ->pluck('total', 'base_uom');

        return view('master.uoms', compact('uoms', 'productCounts'));
    }

    public function storeUom(Request $request)
    {
        $tenantId = Auth::user()?->tenant_id;
        if (!$tenantId) {
            return back()->with('error', 'No active pharmacy tenant found.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'code' => 'nullable|string|max:15',
            'group' => 'nullable|string|max:60',
            'description' => 'nullable|string|max:200',
        ]);

        $cleanName = trim($validated['name']);
        $uoms = TenantRolePermission::getMasterUomsForTenant($tenantId);

        foreach ($uoms as $existing) {
            if (strcasecmp(trim($existing['name']), $cleanName) === 0) {
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => "UOM '{$cleanName}' already exists."], 422);
                }
                return back()->with('error', "Unit of Measurement '{$cleanName}' already exists in your catalog.");
            }
        }

        $newUom = [
            'id' => 'uom_' . substr(md5(strtolower($cleanName) . uniqid()), 0, 10),
            'name' => $cleanName,
            'code' => !empty($validated['code']) ? trim($validated['code']) : substr($cleanName, 0, 6),
            'group' => !empty($validated['group']) ? trim($validated['group']) : 'Custom / General',
            'description' => !empty($validated['description']) ? trim($validated['description']) : '',
        ];

        $uoms[] = $newUom;
        TenantRolePermission::saveMasterUomsForTenant($tenantId, $uoms);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Unit of Measurement '{$cleanName}' created.",
                'uom' => $newUom,
                'uoms' => $uoms,
            ]);
        }

        return back()->with('success', "Unit of Measurement '{$cleanName}' added to Master UOM catalog.");
    }

    public function updateUom(Request $request, string $uomId)
    {
        $tenantId = Auth::user()?->tenant_id;
        if (!$tenantId) {
            return back()->with('error', 'No active pharmacy tenant found.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'code' => 'nullable|string|max:15',
            'group' => 'nullable|string|max:60',
            'description' => 'nullable|string|max:200',
        ]);

        $cleanName = trim($validated['name']);
        $uoms = TenantRolePermission::getMasterUomsForTenant($tenantId);

        foreach ($uoms as $existing) {
            if (($existing['id'] ?? '') !== $uomId && strcasecmp(trim($existing['name']), $cleanName) === 0) {
                return back()->with('error', "Another UOM with the name '{$cleanName}' already exists.");
            }
        }

        $oldName = null;
        $updated = false;
        foreach ($uoms as &$uom) {
            if (($uom['id'] ?? '') === $uomId) {
                $oldName = $uom['name'];
                $uom['name'] = $cleanName;
                $uom['code'] = !empty($validated['code']) ? trim($validated['code']) : substr($cleanName, 0, 6);
                $uom['group'] = !empty($validated['group']) ? trim($validated['group']) : ($uom['group'] ?? 'General');
                $uom['description'] = isset($validated['description']) ? trim($validated['description']) : '';
                $updated = true;
                break;
            }
        }
        unset($uom);

        if (!$updated) {
            return back()->with('error', 'Unit of Measurement not found.');
        }

        TenantRolePermission::saveMasterUomsForTenant($tenantId, $uoms);

        // If the UOM name was changed, cascade update to products in this tenant using the old UOM name
        if ($oldName && $oldName !== $cleanName) {
            Product::where('base_uom', $oldName)->update(['base_uom' => $cleanName]);
        }

        return back()->with('success', "Unit of Measurement '{$cleanName}' updated successfully.");
    }

    public function destroyUom(string $uomId)
    {
        $tenantId = Auth::user()?->tenant_id;
        if (!$tenantId) {
            return back()->with('error', 'No active pharmacy tenant found.');
        }

        $uoms = TenantRolePermission::getMasterUomsForTenant($tenantId);
        $deletedName = null;
        $filtered = [];

        foreach ($uoms as $uom) {
            if (($uom['id'] ?? '') === $uomId) {
                $deletedName = $uom['name'];
                continue;
            }
            $filtered[] = $uom;
        }

        if (!$deletedName) {
            return back()->with('error', 'Unit of Measurement not found.');
        }

        TenantRolePermission::saveMasterUomsForTenant($tenantId, $filtered);

        return back()->with('success', "Unit of Measurement '{$deletedName}' deleted from Master UOM catalog.");
    }

    /**
     * Master Item / Dosage Forms CRUD (Add, Edit, Delete — preserves all existing forms).
     */
    public function itemTypes()
    {
        $tenantId = Auth::user()?->tenant_id;
        $itemTypes = TenantRolePermission::getMasterItemTypesForTenant($tenantId);
        $uoms = TenantRolePermission::getMasterUomsForTenant($tenantId);

        $productCounts = Product::selectRaw('item_type, COUNT(*) as total')
            ->groupBy('item_type')
            ->pluck('total', 'item_type');

        return view('master.item_types', compact('itemTypes', 'uoms', 'productCounts'));
    }

    public function storeItemType(Request $request)
    {
        $tenantId = Auth::user()?->tenant_id;
        if (!$tenantId) {
            return back()->with('error', 'No active pharmacy tenant found.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:80',
            'default_uom' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:200',
        ]);

        $cleanName = trim($validated['name']);
        $slugKey = \Illuminate\Support\Str::slug($cleanName, '_');
        if ($slugKey === '') {
            $slugKey = 'form_' . substr(md5($cleanName . uniqid()), 0, 8);
        }
        $slugKey = substr($slugKey, 0, 48);

        $itemTypes = TenantRolePermission::getMasterItemTypesForTenant($tenantId);

        foreach ($itemTypes as $existing) {
            if (strcasecmp(trim((string) $existing['name']), $cleanName) === 0
                || strcasecmp(trim((string) $existing['key']), $slugKey) === 0) {
                return back()->with('error', "Item / Dosage Form '{$cleanName}' already exists.");
            }
        }

        $itemTypes[] = [
            'id' => 'type_' . substr(md5(strtolower($slugKey) . uniqid()), 0, 10),
            'key' => $slugKey,
            'name' => $cleanName,
            'default_uom' => !empty($validated['default_uom']) ? trim($validated['default_uom']) : 'Unit',
            'description' => !empty($validated['description']) ? trim($validated['description']) : '',
        ];

        TenantRolePermission::saveMasterItemTypesForTenant($tenantId, $itemTypes);

        return back()->with('success', "Item / Dosage Form '{$cleanName}' added successfully.");
    }

    public function updateItemType(Request $request, string $typeId)
    {
        $tenantId = Auth::user()?->tenant_id;
        if (!$tenantId) {
            return back()->with('error', 'No active pharmacy tenant found.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:80',
            'default_uom' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:200',
        ]);

        $cleanName = trim($validated['name']);
        $itemTypes = TenantRolePermission::getMasterItemTypesForTenant($tenantId);

        foreach ($itemTypes as $existing) {
            if (($existing['id'] ?? '') !== $typeId && strcasecmp(trim((string) $existing['name']), $cleanName) === 0) {
                return back()->with('error', "Another Item / Dosage Form named '{$cleanName}' already exists.");
            }
        }

        $updated = false;
        foreach ($itemTypes as &$type) {
            if (($type['id'] ?? '') === $typeId) {
                $type['name'] = $cleanName;
                $type['default_uom'] = !empty($validated['default_uom']) ? trim($validated['default_uom']) : ($type['default_uom'] ?? 'Unit');
                $type['description'] = isset($validated['description']) ? trim($validated['description']) : '';
                $updated = true;
                break;
            }
        }
        unset($type);

        if (!$updated) {
            return back()->with('error', 'Item / Dosage Form not found.');
        }

        TenantRolePermission::saveMasterItemTypesForTenant($tenantId, $itemTypes);

        return back()->with('success', "Item / Dosage Form '{$cleanName}' updated successfully.");
    }

    public function destroyItemType(string $typeId)
    {
        $tenantId = Auth::user()?->tenant_id;
        if (!$tenantId) {
            return back()->with('error', 'No active pharmacy tenant found.');
        }

        $itemTypes = TenantRolePermission::getMasterItemTypesForTenant($tenantId);
        $deletedName = null;
        $filtered = [];

        foreach ($itemTypes as $type) {
            if (($type['id'] ?? '') === $typeId) {
                $deletedName = $type['name'];
                continue;
            }
            $filtered[] = $type;
        }

        if (!$deletedName) {
            return back()->with('error', 'Item / Dosage Form not found.');
        }

        TenantRolePermission::saveMasterItemTypesForTenant($tenantId, $filtered);

        return back()->with('success', "Item / Dosage Form '{$deletedName}' deleted from Master Forms.");
    }

    /**
     * Quick inline stock & batch price adjustment for Admins with mandatory reason logging.
     */
    public function adjustStock(Request $request)
    {
        $tenantId = Auth::user()?->tenant_id;
        $validated = $request->validate([
            'batch_id' => [
                'required',
                \Illuminate\Validation\Rule::exists('product_batches', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'new_quantity' => 'required|integer',
            'selling_price' => 'nullable|numeric|min:0',
            'purchase_cost' => 'nullable|numeric|min:0',
            'update_master_price' => 'nullable|boolean',
            'reason' => 'required|in:Damage,Expiry,Breakage,Audit Recount,Other',
            'notes' => 'nullable|string',
        ]);

        try {
            $adjustment = $this->adjustmentService->adjustBatchQuantity(
                (int) $validated['batch_id'],
                (int) $validated['new_quantity'],
                $validated['reason'],
                Auth::id() ?? 1,
                $validated['notes'] ?? null,
                isset($validated['selling_price']) ? (float) $validated['selling_price'] : null,
                isset($validated['purchase_cost']) ? (float) $validated['purchase_cost'] : null,
                $request->boolean('update_master_price')
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Batch updated successfully (Stock: {$adjustment->new_quantity}, Reason: {$adjustment->reason}).",
                    'adjustment' => $adjustment,
                ]);
            }

            return back()->with('success', "Batch #{$adjustment->batch->batch_number} stock & price updated successfully.");
        } catch (Exception $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            return back()->with('error', $e->getMessage());
        }
    }
}
