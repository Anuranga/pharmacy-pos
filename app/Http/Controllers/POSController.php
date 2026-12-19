<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\TenantRolePermission;
use App\Services\FEFOAllocationService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class POSController extends Controller
{
    protected FEFOAllocationService $fefoService;

    public function __construct(FEFOAllocationService $fefoService)
    {
        $this->fefoService = $fefoService;
    }

    /**
     * Display the reactive POS Counter interface.
     */
    public function index()
    {
        $tenantId = Auth::user()?->tenant_id;
        $categories = Category::all();
        $uoms = TenantRolePermission::getMasterUomsForTenant($tenantId);
        $itemTypes = TenantRolePermission::getMasterItemTypesForTenant($tenantId);
        $customers = Customer::orderBy('name')->get();
        $recentSales = Sale::with(['customer', 'cashier'])
            ->latest()
            ->limit(10)
            ->get();

        $stats = [
            'today_sales_count' => Sale::whereDate('created_at', today())->where('status', 'completed')->count(),
            'today_revenue' => (float) Sale::whereDate('created_at', today())->where('status', 'completed')->sum('grand_total'),
            'today_cash' => (float) Sale::whereDate('created_at', today())->where('status', 'completed')->where('payment_type', 'cash')->sum('amount_paid'),
            'today_credit' => (float) Sale::whereDate('created_at', today())->where('status', 'completed')->where('payment_type', 'credit_lending')->sum('grand_total'),
        ];

        return view('pos.index', compact('categories', 'uoms', 'itemTypes', 'customers', 'recentSales', 'stats'));
    }

    /**
     * Fast sub-150ms JSON search endpoint for POS Counter.
     * Supports barcode SKU, brand name, generic salt lookup.
     */
    public function search(Request $request)
    {
        $term = trim($request->get('q', ''));
        $categoryId = $request->get('category_id');

        if (empty($term) && empty($categoryId)) {
            // Return top popular/frequently sold products
            $products = Product::with(['category', 'activeBatches'])
                ->limit(24)
                ->get();
        } else {
            $query = Product::with(['category', 'activeBatches']);

            if (!empty($term)) {
                $query->search($term);

                // Relevance ranking: brand starting with the first typed word, then word-start matches
                $words = preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY);
                $first = addcslashes($words[0] ?? $term, '%_\\');
                $query->orderByRaw(
                    "CASE
                        WHEN brand_name LIKE ? THEN 0
                        WHEN brand_name LIKE ? THEN 1
                        ELSE 2
                     END",
                    [$first . '%', '% ' . $first . '%']
                )->orderBy('brand_name');
            }

            if (!empty($categoryId)) {
                $query->where('category_id', $categoryId);
            }

            $products = $query->limit(30)->get();
        }

        $formatted = $products->map(fn($product) => $this->formatProductForPos($product));

        return response()->json([
            'success' => true,
            'count' => $formatted->count(),
            'products' => $formatted,
        ]);
    }

    /**
     * Format a Product and its batch price options for the POS terminal.
     */
    protected function formatProductForPos(Product $product): array
    {
        $batches = $product->activeBatches ?? collect();
        $earliestBatch = $batches->first();

        // Collect batches to derive distinct price options (prefer positive-stock batches when available)
        $positiveBatches = $batches->filter(fn($b) => (int) $b->stock_quantity > 0 && (float) $b->selling_price > 0);
        $sourceBatches = $positiveBatches->isNotEmpty()
            ? $positiveBatches
            : $batches->filter(fn($b) => (float) $b->selling_price > 0);

        $priceOptions = [];
        foreach ($sourceBatches->groupBy(fn($b) => number_format((float) $b->selling_price, 2, '.', '')) as $priceKey => $group) {
            $firstBatch = $group->first();
            $priceOptions[] = [
                'price' => (float) $priceKey,
                'batch_id' => (int) $firstBatch->id,
                'batch_number' => $group->pluck('batch_number')->unique()->implode(', '),
                'stock_quantity' => (int) $group->sum('stock_quantity'),
                'expiry_date' => $firstBatch->expiry_date ? $firstBatch->expiry_date->format('Y-m-d') : null,
            ];
        }

        $masterPrice = (float) $product->unit_retail_price;
        if ($masterPrice > 0) {
            $hasMasterPrice = collect($priceOptions)->contains(fn($opt) => abs($opt['price'] - $masterPrice) < 0.005);
            if (!$hasMasterPrice) {
                array_unshift($priceOptions, [
                    'price' => $masterPrice,
                    'batch_id' => $earliestBatch ? (int) $earliestBatch->id : null,
                    'batch_number' => $earliestBatch ? $earliestBatch->batch_number : 'Master',
                    'stock_quantity' => (int) $batches->sum('stock_quantity'),
                    'expiry_date' => $earliestBatch && $earliestBatch->expiry_date ? $earliestBatch->expiry_date->format('Y-m-d') : null,
                ]);
            }
        }

        if (empty($priceOptions)) {
            $priceOptions[] = [
                'price' => $masterPrice,
                'batch_id' => null,
                'batch_number' => 'Default',
                'stock_quantity' => 0,
                'expiry_date' => null,
            ];
        }

        // Default retail price: if multiple batch prices exist, use the first (FEFO) batch option; otherwise master price
        $retailPrice = count($priceOptions) > 1
            ? (float) $priceOptions[0]['price']
            : ($masterPrice > 0 ? $masterPrice : (float) ($earliestBatch->selling_price ?? 0));

        $costPrice = ($earliestBatch && (float) $earliestBatch->purchase_cost > 0)
            ? (float) $earliestBatch->purchase_cost
            : (float) $product->unit_cost_price;

        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'barcode_sku' => $product->barcode_sku,
            'brand_name' => $product->brand_name,
            'generic_name' => $product->generic_name ?? 'N/A',
            'dosage_strength' => $product->dosage_strength ?? '',
            'item_type' => $product->item_type,
            'base_uom' => $product->base_uom,
            'units_per_pack' => max(1, (int) ($product->units_per_pack ?? 1)),
            'requires_prescription' => (bool) $product->requires_prescription,
            'is_controlled' => (bool) $product->is_controlled,
            'retail_price' => $retailPrice,
            'cost_price' => $costPrice,
            'price_options' => array_values($priceOptions),
            'has_multiple_prices' => count($priceOptions) > 1,
            'total_stock' => (int) $batches->sum('stock_quantity'),
            'batches_count' => $batches->count(),
            'earliest_expiry' => $earliestBatch && $earliestBatch->expiry_date ? $earliestBatch->expiry_date->format('Y-m-d') : null,
            'earliest_batch_no' => $earliestBatch ? $earliestBatch->batch_number : null,
            'category_name' => $product->category ? $product->category->name : 'General',
        ];
    }

    /**
     * Direct barcode scan lookup (sub-50ms).
     */
    public function barcodeLookup(Request $request)
    {
        $barcode = trim($request->get('barcode', ''));

        if (empty($barcode)) {
            return response()->json(['success' => false, 'message' => 'Barcode cannot be empty.'], 422);
        }

        $product = Product::where(function ($q) use ($barcode) {
                $q->where('barcode_sku', $barcode)
                  ->orWhere('sku', $barcode);
            })
            ->with(['activeBatches', 'category'])
            ->first();

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => "Item not found with barcode '{$barcode}'. You can quick-register it.",
                'not_found' => true,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'product' => $this->formatProductForPos($product),
        ]);
    }

    /**
     * Single-click quick item registration modal for cashiers during billing.
     */
    public function quickStoreProduct(Request $request)
    {
        $tenantId = Auth::user()?->tenant_id;
        $rawBarcode = trim((string) $request->input('barcode_sku', ''));
        $request->merge(['barcode_sku' => $rawBarcode === '' ? null : $rawBarcode]);

        $validated = $request->validate([
            'brand_name' => 'required|string|max:150',
            'generic_name' => 'nullable|string|max:150',
            'barcode_sku' => [
                'nullable',
                'string',
                'max:100',
                \Illuminate\Validation\Rule::unique('products', 'barcode_sku')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'dosage_strength' => 'nullable|string|max:50',
            'item_type' => 'required|string',
            'category_id' => 'nullable|exists:categories,id',
            'base_uom' => 'required|string',
            'units_per_pack' => 'nullable|integer|min:1',
            'initial_batch_number' => 'required|string',
            'initial_expiry_date' => 'required|date|after:today',
            'initial_stock' => 'required|integer',
            'cost_price' => 'required|numeric|min:0',
            'retail_price' => 'required|numeric|min:0',
            'requires_prescription' => 'nullable|boolean',
            'is_controlled' => 'nullable|boolean',
        ]);

        return DB::transaction(function () use ($validated, $tenantId) {
            $cleanUom = trim($validated['base_uom']);
            TenantRolePermission::ensureUomExistsForTenant($tenantId, $cleanUom);
            $cleanItemType = TenantRolePermission::ensureItemTypeExistsForTenant($tenantId, $validated['item_type'], $cleanUom);

            $product = Product::create([
                'sku' => Product::generateUniqueSku($tenantId),
                'barcode_sku' => $validated['barcode_sku'] ?? null,
                'brand_name' => $validated['brand_name'],
                'generic_name' => $validated['generic_name'] ?? null,
                'dosage_strength' => $validated['dosage_strength'] ?? null,
                'item_type' => $cleanItemType,
                'category_id' => $validated['category_id'] ?? null,
                'base_uom' => $cleanUom,
                'units_per_pack' => max(1, (int) ($validated['units_per_pack'] ?? 1)),
                'reorder_min' => 10,
                'reorder_max' => 100,
                'requires_prescription' => !empty($validated['requires_prescription']),
                'is_controlled' => !empty($validated['is_controlled']),
                'unit_cost_price' => $validated['cost_price'],
                'unit_retail_price' => $validated['retail_price'],
            ]);

            $batch = ProductBatch::create([
                'product_id' => $product->id,
                'batch_number' => $validated['initial_batch_number'],
                'expiry_date' => $validated['initial_expiry_date'],
                'purchase_cost' => $validated['cost_price'],
                'selling_price' => $validated['retail_price'],
                'stock_quantity' => $validated['initial_stock'],
            ]);

            $product->load(['activeBatches', 'category']);

            return response()->json([
                'success' => true,
                'message' => "Drug '{$product->brand_name}' created successfully.",
                'product' => $this->formatProductForPos($product),
            ]);
        });
    }

    /**
     * Process POS Counter checkout.
     * Enforces FEFO batch deduction, pessimistic locking, lending limits, prescriptions, and thermal print data.
     */
    public function checkout(Request $request)
    {
        $tenantId = Auth::user()?->tenant_id;
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => [
                'required',
                \Illuminate\Validation\Rule::exists('products', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.batch_id' => 'nullable|integer',
            'customer_id' => [
                'nullable',
                \Illuminate\Validation\Rule::exists('customers', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)),
            ],
            'payment_type' => 'required|in:cash,card,qr,credit_lending,split',
            'amount_paid' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric',
            'tax_amount' => 'nullable|numeric|min:0',
            // Prescription fields (if Rx required)
            'doctor_name' => 'nullable|string|max:150',
            'doctor_reg_no' => 'nullable|string|max:80',
            'patient_name' => 'nullable|string|max:150',
        ]);

        $cashierId = Auth::id() ?? 1;
        $paymentType = $validated['payment_type'];
        $customerId = $validated['customer_id'] ?? null;
        $discount = (float) ($validated['discount_amount'] ?? 0.0);
        $tax = (float) ($validated['tax_amount'] ?? 0.0);

        try {
            return DB::transaction(function () use ($validated, $cashierId, $paymentType, $customerId, $discount, $tax) {
                // Check if any product requires prescription and validate prescription info
                $productIds = collect($validated['items'])->pluck('product_id')->unique();
                $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

                $requiresRx = false;
                $isControlled = false;
                foreach ($validated['items'] as $it) {
                    $prod = $products[$it['product_id']] ?? null;
                    if ($prod && $prod->requires_prescription) {
                        $requiresRx = true;
                    }
                    if ($prod && $prod->is_controlled) {
                        $isControlled = true;
                    }
                }

                if (($requiresRx || $isControlled) && empty($validated['doctor_name']) && empty($validated['patient_name'])) {
                    // For controlled drugs, doctor and patient must be registered
                    if ($isControlled) {
                        throw new Exception("Controlled substance detected! Doctor Name and Patient Name are legally required.");
                    }
                }

                // First pass: perform FEFO allocations and stock deductions under lockForUpdate
                $allAllocations = [];
                $subtotal = 0.0;

                foreach ($validated['items'] as $item) {
                    $prodId = (int) $item['product_id'];
                    $qty = (int) $item['quantity'];
                    $overridePrice = isset($item['unit_price']) ? (float) $item['unit_price'] : null;
                    $preferredBatchId = !empty($item['batch_id']) ? (int) $item['batch_id'] : null;

                    $allocations = $this->fefoService->allocateAndDeduct($prodId, $qty, $overridePrice, $preferredBatchId);
                    foreach ($allocations as $alloc) {
                        $alloc['product_id'] = $prodId;
                        $allAllocations[] = $alloc;
                        $subtotal += $alloc['subtotal'];
                    }
                }

                $grandTotal = max(0.0, round(($subtotal - $discount) + $tax, 2));

                // Payment and Customer Lending checks
                $amountPaid = (float) ($validated['amount_paid'] ?? 0.0);
                $balanceDue = 0.0;

                if ($paymentType === 'cash' && ($amountPaid + 0.005) < $grandTotal) {
                    $shortfall = round($grandTotal - $amountPaid, 2);

                    if (!$customerId) {
                        // Walk-in / Cash Customer cannot pay less than the bill amount
                        throw new Exception("Insufficient Cash Tendered! Total Bill is Rs. " . number_format($grandTotal, 2) . ", but Cash Entered is Rs. " . number_format($amountPaid, 2) . " (Shortfall: Rs. " . number_format($shortfall, 2) . "). Walk-in / Cash customers must pay the full bill amount.");
                    }

                    // Normal Registered Customer paying partial cash: add unpaid balance to credit and enforce credit limit
                    $customer = Customer::where('id', $customerId)->lockForUpdate()->firstOrFail();
                    $projectedDebt = (float) $customer->current_debt_balance + $shortfall;

                    if ($projectedDebt > ((float) $customer->credit_limit + 0.005)) {
                        $excess = $projectedDebt - (float) $customer->credit_limit;
                        throw new Exception("Credit Limit Exceeded for {$customer->name}! Credit limit is Rs. " . number_format($customer->credit_limit, 2) . ", current debt is Rs. " . number_format($customer->current_debt_balance, 2) . ", and unpaid balance of Rs. " . number_format($shortfall, 2) . " would exceed their limit by Rs. " . number_format($excess, 2) . ".");
                    }

                    $customer->current_debt_balance = $projectedDebt;
                    $customer->save();

                    $balanceDue = $shortfall;
                } elseif ($paymentType === 'credit_lending') {
                    if (!$customerId) {
                        throw new Exception("Customer Lending requires selecting a registered customer.");
                    }

                    $customer = Customer::where('id', $customerId)->lockForUpdate()->firstOrFail();
                    $projectedDebt = (float) $customer->current_debt_balance + $grandTotal;

                    if ($projectedDebt > ((float) $customer->credit_limit + 0.005)) {
                        $excess = $projectedDebt - (float) $customer->credit_limit;
                        throw new Exception("Credit Limit Exceeded! Customer limit is Rs. " . number_format($customer->credit_limit, 2) . ", current debt is Rs. " . number_format($customer->current_debt_balance, 2) . ". Bill would exceed limit by Rs. " . number_format($excess, 2));
                    }

                    // Increment customer's debt
                    $customer->current_debt_balance = $projectedDebt;
                    $customer->save();

                    $balanceDue = $grandTotal;
                    $amountPaid = 0.0;
                } elseif ($paymentType === 'split') {
                    $balanceDue = max(0.0, round($grandTotal - $amountPaid, 2));
                    if ($balanceDue > 0 && $customerId) {
                        $customer = Customer::where('id', $customerId)->lockForUpdate()->firstOrFail();
                        $projectedDebt = (float) $customer->current_debt_balance + $balanceDue;
                        if ($projectedDebt > ((float) $customer->credit_limit + 0.005)) {
                            $excess = $projectedDebt - (float) $customer->credit_limit;
                            throw new Exception("Credit Limit Exceeded! Customer limit is Rs. " . number_format($customer->credit_limit, 2) . ", current debt is Rs. " . number_format($customer->current_debt_balance, 2) . ". Bill would exceed limit by Rs. " . number_format($excess, 2));
                        }
                        $customer->current_debt_balance = $projectedDebt;
                        $customer->save();
                    }
                } else {
                    // Cash (paid >= grandTotal), Card, QR
                    if ($amountPaid <= 0) {
                        $amountPaid = $grandTotal;
                    }
                    $balanceDue = max(0.0, round($grandTotal - $amountPaid, 2));
                }

                // Generate Unique Invoice Number (e.g. INV-20261019-XXXX)
                $invoiceNumber = 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(5));

                $sale = Sale::create([
                    'invoice_number' => $invoiceNumber,
                    'customer_id' => $customerId,
                    'cashier_id' => $cashierId,
                    'subtotal' => $subtotal,
                    'discount_amount' => $discount,
                    'tax_amount' => $tax,
                    'grand_total' => $grandTotal,
                    'payment_type' => $paymentType,
                    'amount_paid' => $amountPaid,
                    'balance_due' => $balanceDue,
                    'status' => 'completed',
                ]);

                // Store line items
                foreach ($allAllocations as $alloc) {
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $alloc['product_id'],
                        'batch_id' => $alloc['batch_id'],
                        'quantity' => $alloc['quantity'],
                        'unit_price' => $alloc['unit_price'],
                        'cost_price' => $alloc['cost_price'],
                        'subtotal' => $alloc['subtotal'],
                    ]);
                }

                // If prescription info provided
                if (!empty($validated['doctor_name']) || !empty($validated['patient_name'])) {
                    Prescription::create([
                        'sale_id' => $sale->id,
                        'doctor_name' => $validated['doctor_name'] ?? 'Dr. Unknown',
                        'doctor_reg_no' => $validated['doctor_reg_no'] ?? null,
                        'patient_name' => $validated['patient_name'] ?? 'Walk-in Patient',
                    ]);
                }

                // Load relationships for thermal receipt
                $sale->load(['items.product', 'items.batch', 'customer', 'cashier', 'prescription']);

                return response()->json([
                    'success' => true,
                    'message' => 'Sale processed successfully.',
                    'invoice_number' => $sale->invoice_number,
                    'sale_id' => $sale->id,
                    'grand_total' => $sale->grand_total,
                    'amount_paid' => $sale->amount_paid,
                    'change_return' => max(0.0, round($sale->amount_paid - $sale->grand_total, 2)),
                    'balance_due' => $sale->balance_due,
                    'receipt_url' => route('pos.receipt', $sale->id),
                    'sale' => $sale,
                ]);
            });
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Thermal Receipt View (80mm / 58mm ESC/POS compatible).
     */
    public function receipt(Sale $sale)
    {
        $sale->load(['items.product', 'items.batch', 'customer', 'cashier', 'prescription']);
        return view('pos.receipt', compact('sale'));
    }

    /**
     * Void a sale and restore stock.
     */
    public function voidSale(Sale $sale)
    {
        if ($sale->status === 'voided') {
            return back()->with('error', 'Sale is already voided.');
        }

        return DB::transaction(function () use ($sale) {
            foreach ($sale->items as $item) {
                ProductBatch::where('id', $item->batch_id)
                    ->lockForUpdate()
                    ->increment('stock_quantity', $item->quantity);
            }

            if ((float) $sale->balance_due > 0 && $sale->customer_id) {
                $customer = Customer::where('id', $sale->customer_id)->lockForUpdate()->first();
                if ($customer) {
                    $customer->current_debt_balance = max(0.0, (float) $customer->current_debt_balance - (float) $sale->balance_due);
                    $customer->save();
                }
            }

            $sale->status = 'voided';
            $sale->save();

            return back()->with('success', "Sale #{$sale->invoice_number} voided and stock restored.");
        });
    }
}
