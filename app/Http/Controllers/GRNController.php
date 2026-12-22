<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Grn;
use App\Models\GrnItem;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Supplier;
use App\Models\TenantRolePermission;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GRNController extends Controller
{
    /**
     * List all Goods Received Notes.
     */
    public function index(Request $request)
    {
        $query = Grn::with(['supplier', 'receiver', 'items.product'])->latest();

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->where('grn_number', 'like', "%{$term}%")
                  ->orWhere('invoice_number', 'like', "%{$term}%");
            });
        }

        $grns = $query->paginate(15);
        $suppliers = Supplier::orderBy('name')->get();

        return view('grn.index', compact('grns', 'suppliers'));
    }

    /**
     * Show form to create new GRN.
     */
    public function create()
    {
        $suppliers = Supplier::orderBy('name')->get();
        $products = Product::orderBy('brand_name')->get();
        $uoms = TenantRolePermission::getMasterUomsForTenant(Auth::user()?->tenant_id);
        $nextGrnNumber = 'GRN-' . date('Ymd') . '-' . strtoupper(Str::random(4));

        return view('grn.create', compact('suppliers', 'products', 'uoms', 'nextGrnNumber'));
    }

    /**
     * Store and finalize a new GRN.
     * Updates inventory batches, recalculates product average cost, and updates supplier accounts payable.
     */
    public function store(Request $request)
    {
        $tenantId = Auth::user()?->tenant_id;
        $validated = $request->validate([
            'supplier_id' => [
                'required',
                \Illuminate\Validation\Rule::exists('suppliers', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'invoice_number' => 'nullable|string|max:100',
            'invoice_date' => 'required|date',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => [
                'required',
                \Illuminate\Validation\Rule::exists('products', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'items.*.batch_number' => 'required|string|max:100',
            'items.*.expiry_date' => 'required|date|after:today',
            'items.*.base_uom' => 'nullable|string|max:40',
            'items.*.purchase_uom' => 'nullable|in:unit,pack',
            'items.*.units_per_pack' => 'nullable|integer|min:1',
            'items.*.quantity_received' => 'required|integer|min:1',
            'items.*.free_bonus_qty' => 'nullable|integer|min:0',
            'items.*.cost_price' => 'required|numeric|min:0',
            'items.*.retail_price' => 'required|numeric|min:0',
            'items.*.pack_cost_price' => 'nullable|numeric|min:0',
            'items.*.pack_retail_price' => 'nullable|numeric|min:0',
        ]);

        return DB::transaction(function () use ($validated) {
            $userId = Auth::id() ?? 1;
            $supplier = Supplier::where('id', $validated['supplier_id'])->lockForUpdate()->firstOrFail();

            $grnNumber = 'GRN-' . date('Ymd') . '-' . strtoupper(Str::random(4));

            $totalAmount = 0.0;
            $grnItemsData = [];

            foreach ($validated['items'] as $item) {
                $purchaseUom = $item['purchase_uom'] ?? 'unit';
                $unitsPerPack = ($purchaseUom === 'pack') ? max(1, (int) ($item['units_per_pack'] ?? 1)) : 1;

                $enteredQty = (int) $item['quantity_received'];
                $enteredBonus = (int) ($item['free_bonus_qty'] ?? 0);

                if ($purchaseUom === 'pack' && $unitsPerPack > 1) {
                    $packsReceived = $enteredQty;
                    $bonusPacks = $enteredBonus;
                    $baseQtyReceived = $enteredQty * $unitsPerPack;
                    $baseBonusQty = $enteredBonus * $unitsPerPack;

                    $unitCost = (float) $item['cost_price'];
                    $unitRetail = (float) $item['retail_price'];
                    $packCost = isset($item['pack_cost_price']) && (float) $item['pack_cost_price'] > 0
                        ? (float) $item['pack_cost_price']
                        : round($unitCost * $unitsPerPack, 2);
                    $packRetail = isset($item['pack_retail_price']) && (float) $item['pack_retail_price'] > 0
                        ? (float) $item['pack_retail_price']
                        : round($unitRetail * $unitsPerPack, 2);

                    $lineSubtotal = round($packsReceived * $packCost, 2);
                } else {
                    $purchaseUom = 'unit';
                    $packsReceived = null;
                    $bonusPacks = null;
                    $baseQtyReceived = $enteredQty;
                    $baseBonusQty = $enteredBonus;
                    $unitCost = (float) $item['cost_price'];
                    $unitRetail = (float) $item['retail_price'];
                    $packCost = null;
                    $packRetail = null;

                    $lineSubtotal = round($baseQtyReceived * $unitCost, 2);
                }

                $totalAmount += $lineSubtotal;

                $grnItemsData[] = [
                    'product_id' => $item['product_id'],
                    'batch_number' => trim($item['batch_number']),
                    'expiry_date' => $item['expiry_date'],
                    'base_uom' => !empty($item['base_uom']) ? trim($item['base_uom']) : null,
                    'purchase_uom' => $purchaseUom,
                    'units_per_pack' => $unitsPerPack,
                    'packs_received' => $packsReceived,
                    'bonus_packs' => $bonusPacks,
                    'pack_cost_price' => $packCost,
                    'pack_retail_price' => $packRetail,
                    'quantity_received' => $baseQtyReceived,
                    'free_bonus_qty' => $baseBonusQty,
                    'cost_price' => $unitCost,
                    'retail_price' => $unitRetail,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $targetBranchId = Auth::user()?->activeBranchId()
                ?? Branch::ensureMainBranchForTenant((int) Auth::user()->tenant_id)->id;

            // Create GRN
            $grn = Grn::create([
                'branch_id' => $targetBranchId,
                'grn_number' => $grnNumber,
                'supplier_id' => $supplier->id,
                'invoice_number' => $validated['invoice_number'] ?? null,
                'invoice_date' => $validated['invoice_date'],
                'total_amount' => $totalAmount,
                'paid_amount' => 0.00,
                'status' => 'Received',
                'received_by' => $userId,
                'notes' => $validated['notes'] ?? null,
            ]);

            // Process GRN items & inventory batches
            foreach ($grnItemsData as $itemData) {
                $selectedBaseUom = $itemData['base_uom'] ?? null;
                unset($itemData['base_uom']);

                $itemData['grn_id'] = $grn->id;
                GrnItem::create($itemData);

                $totalQtyAdded = $itemData['quantity_received'] + $itemData['free_bonus_qty'];

                // Update or create product_batch under lock (strictly scoped to target branch)
                $batch = ProductBatch::withoutGlobalScope('branch')
                    ->where('tenant_id', Auth::user()->tenant_id)
                    ->where('branch_id', $targetBranchId)
                    ->where('product_id', $itemData['product_id'])
                    ->where('batch_number', $itemData['batch_number'])
                    ->lockForUpdate()
                    ->first();

                if ($batch) {
                    $batch->stock_quantity += $totalQtyAdded;
                    $batch->purchase_cost = $itemData['cost_price'];
                    $batch->selling_price = $itemData['retail_price'];
                    $batch->expiry_date = $itemData['expiry_date'];
                    $batch->supplier_id = $supplier->id;
                    $batch->save();
                } else {
                    ProductBatch::withoutGlobalScope('branch')->create([
                        'tenant_id' => Auth::user()->tenant_id,
                        'branch_id' => $targetBranchId,
                        'product_id' => $itemData['product_id'],
                        'batch_number' => $itemData['batch_number'],
                        'expiry_date' => $itemData['expiry_date'],
                        'purchase_cost' => $itemData['cost_price'],
                        'selling_price' => $itemData['retail_price'],
                        'stock_quantity' => $totalQtyAdded,
                        'supplier_id' => $supplier->id,
                    ]);
                }

                // Recalculate average purchase cost and update product retail price, UOM & pack size
                $product = Product::where('id', $itemData['product_id'])->first();
                if ($product) {
                    $product->unit_cost_price = $itemData['cost_price'];
                    $product->unit_retail_price = $itemData['retail_price'];
                    if (!empty($selectedBaseUom)) {
                        $product->base_uom = $selectedBaseUom;
                        TenantRolePermission::ensureUomExistsForTenant(Auth::user()?->tenant_id, $selectedBaseUom);
                    }
                    if ($itemData['purchase_uom'] === 'pack' && $itemData['units_per_pack'] > 1) {
                        $product->units_per_pack = $itemData['units_per_pack'];
                    }
                    $product->save();
                }
            }

            // Append invoice total to Supplier's Accounts Payable ledger
            $supplier->current_balance += $totalAmount;
            $supplier->save();

            return redirect()->route('grn.show', $grn->id)
                ->with('success', "GRN #{$grn->grn_number} saved and inventory updated successfully.");
        });
    }

    /**
     * Show GRN details.
     */
    public function show(Grn $grn)
    {
        $grn->load(['supplier', 'receiver', 'items.product']);
        return view('grn.show', compact('grn'));
    }

    /**
     * Item-Wise GRN History Report.
     * Select any medication to view historical log of all suppliers who provided the drug,
     * GRN numbers, batch numbers, cost fluctuations, and receipt dates.
     */
    public function itemHistory(Request $request)
    {
        $products = Product::orderBy('brand_name')->get();
        $selectedProductId = $request->get('product_id', $products->first()?->id);

        $selectedProduct = null;
        $history = collect();

        if ($selectedProductId) {
            $selectedProduct = Product::with(['category'])->find($selectedProductId);

            if ($selectedProduct) {
                $history = GrnItem::where('product_id', $selectedProduct->id)
                    ->with(['grn.supplier', 'grn.receiver'])
                    ->join('grns', 'grn_items.grn_id', '=', 'grns.id')
                    ->orderBy('grns.invoice_date', 'desc')
                    ->select('grn_items.*')
                    ->get();
            }
        }

        return view('grn.item_history', compact('products', 'selectedProduct', 'history', 'selectedProductId'));
    }
}
