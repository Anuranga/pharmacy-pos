<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StockTransferController extends Controller
{
    /**
     * Monitor all Inter-Branch Stock Transfers (Internal GRNs).
     * Non-monetary stock movements between branches of the same shop owner (tenant).
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;
        Branch::ensureMainBranchForTenant($tenantId);

        $branches = Branch::orderByDesc('is_main')->orderBy('name')->get();
        $lockedBranchId = $user->isLockedToBranch() ? $user->activeBranchId() : null;

        $query = StockTransfer::with(['fromBranch', 'toBranch', 'creator', 'receiver', 'items.product'])
            ->latest('transfer_date')
            ->latest('id');

        if ($lockedBranchId) {
            // Branch staff can monitor outgoing transfers from their branch and incoming transfers to their branch
            $query->where(function ($q) use ($lockedBranchId) {
                $q->where('from_branch_id', $lockedBranchId)
                  ->orWhere('to_branch_id', $lockedBranchId);
            });
        } elseif ($user->activeBranchId()) {
            // Admin filtered to a specific active branch
            $activeId = $user->activeBranchId();
            if (!$request->filled('from_branch_id') && !$request->filled('to_branch_id')) {
                $query->where(function ($q) use ($activeId) {
                    $q->where('from_branch_id', $activeId)
                      ->orWhere('to_branch_id', $activeId);
                });
            }
        }

        if ($request->filled('from_branch_id')) {
            $query->where('from_branch_id', (int) $request->from_branch_id);
        }
        if ($request->filled('to_branch_id')) {
            $query->where('to_branch_id', (int) $request->to_branch_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('start_date')) {
            $query->whereDate('transfer_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('transfer_date', '<=', $request->end_date);
        }

        $statsAgg = (clone $query)
            ->selectRaw("
                COUNT(*) as total_transfers,
                COALESCE(SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END), 0) as in_transit_count,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) as completed_count,
                COALESCE(SUM(CASE WHEN status != 'cancelled' THEN total_quantity ELSE 0 END), 0) as total_units_moved,
                COALESCE(SUM(CASE WHEN status != 'cancelled' THEN reference_cost_value ELSE 0 END), 0) as total_ref_value
            ")
            ->first();

        $stats = [
            'total_transfers' => (int) ($statsAgg->total_transfers ?? 0),
            'in_transit_count' => (int) ($statsAgg->in_transit_count ?? 0),
            'completed_count' => (int) ($statsAgg->completed_count ?? 0),
            'total_units_moved' => (int) ($statsAgg->total_units_moved ?? 0),
            'total_ref_value' => (float) ($statsAgg->total_ref_value ?? 0),
        ];

        $transfers = $query->paginate(20);

        return view('transfers.index', compact('transfers', 'branches', 'stats', 'lockedBranchId'));
    }

    /**
     * Show Inter-Branch Stock Transfer (Internal GRN) creation form.
     */
    public function create()
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;
        Branch::ensureMainBranchForTenant($tenantId);

        $branches = Branch::where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get();

        $lockedBranchId = $user->isLockedToBranch() ? $user->activeBranchId() : null;
        $defaultFromBranchId = $lockedBranchId
            ?? $user->activeBranchId()
            ?? $branches->first()?->id;

        $nextTransferNumber = 'TRF-' . date('Ymd') . '-' . strtoupper(Str::random(4));

        return view('transfers.create', compact(
            'branches',
            'lockedBranchId',
            'defaultFromBranchId',
            'nextTransferNumber'
        ));
    }

    /**
     * Live JSON search of available stock batches at a specific source branch.
     */
    public function branchBatches(Request $request)
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;

        $branchId = $user->isLockedToBranch()
            ? (int) $user->activeBranchId()
            : (int) $request->get('branch_id');

        if (!$branchId) {
            return response()->json(['batches' => []]);
        }

        // Verify branch belongs to this tenant
        $branchExists = Branch::where('id', $branchId)->where('tenant_id', $tenantId)->exists();
        if (!$branchExists) {
            return response()->json(['batches' => []], 403);
        }

        $q = trim((string) $request->get('q', ''));

        $batchesQuery = ProductBatch::withoutGlobalScope('branch')
            ->where('product_batches.tenant_id', $tenantId)
            ->where('product_batches.branch_id', $branchId)
            ->where('product_batches.stock_quantity', '>', 0)
            ->with('product:id,sku,barcode_sku,brand_name,generic_name,base_uom,unit_cost_price,unit_retail_price');

        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $batchesQuery->where(function ($sub) use ($like) {
                $sub->where('product_batches.batch_number', 'like', $like)
                    ->orWhereHas('product', function ($pq) use ($like) {
                        $pq->where('brand_name', 'like', $like)
                           ->orWhere('generic_name', 'like', $like)
                           ->orWhere('sku', 'like', $like)
                           ->orWhere('barcode_sku', 'like', $like);
                    });
            });
        }

        $batches = $batchesQuery
            ->orderBy('product_batches.expiry_date', 'asc')
            ->limit(40)
            ->get()
            ->map(function (ProductBatch $b) {
                return [
                    'batch_id' => $b->id,
                    'product_id' => $b->product_id,
                    'sku' => $b->product?->sku ?? '',
                    'brand_name' => $b->product?->brand_name ?? 'Unknown',
                    'generic_name' => $b->product?->generic_name ?? '',
                    'base_uom' => $b->product?->base_uom ?? 'Unit',
                    'batch_number' => $b->batch_number,
                    'expiry_date' => $b->expiry_date ? $b->expiry_date->format('Y-m-d') : '',
                    'available_qty' => (int) $b->stock_quantity,
                    'unit_cost' => (float) $b->purchase_cost,
                    'unit_retail' => (float) $b->selling_price,
                ];
            });

        return response()->json(['batches' => $batches]);
    }

    /**
     * Execute an Inter-Branch Stock Transfer (Internal GRN — Non-Monetary Movement).
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;

        if ($user->isLockedToBranch()) {
            $request->merge(['from_branch_id' => $user->activeBranchId()]);
        }

        $validated = $request->validate([
            'from_branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)->where('is_active', true)),
            ],
            'to_branch_id' => [
                'required',
                'integer',
                'different:from_branch_id',
                Rule::exists('branches', 'id')->where(fn($q) => $q->where('tenant_id', $tenantId)->where('is_active', true)),
            ],
            'transfer_date' => 'required|date',
            'transfer_mode' => 'required|in:completed,in_transit',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.source_batch_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        try {
            $transfer = DB::transaction(function () use ($validated, $user, $tenantId) {
                $fromBranchId = (int) $validated['from_branch_id'];
                $toBranchId = (int) $validated['to_branch_id'];
                $isInstantReceive = ($validated['transfer_mode'] === 'completed');

                $transferNumber = 'TRF-' . date('Ymd') . '-' . strtoupper(Str::random(4));
                while (StockTransfer::withoutGlobalScopes()->where('transfer_number', $transferNumber)->exists()) {
                    $transferNumber = 'TRF-' . date('Ymd') . '-' . strtoupper(Str::random(4));
                }

                $transfer = StockTransfer::create([
                    'tenant_id' => $tenantId,
                    'transfer_number' => $transferNumber,
                    'from_branch_id' => $fromBranchId,
                    'to_branch_id' => $toBranchId,
                    'transfer_date' => $validated['transfer_date'],
                    'status' => $isInstantReceive ? 'completed' : 'in_transit',
                    'total_items' => 0,
                    'total_quantity' => 0,
                    'reference_cost_value' => 0,
                    'notes' => $validated['notes'] ?? null,
                    'created_by' => $user->id,
                    'received_by' => $isInstantReceive ? $user->id : null,
                    'received_at' => $isInstantReceive ? now() : null,
                ]);

                $totalQty = 0;
                $totalItems = 0;
                $totalRefCost = 0.0;

                foreach ($validated['items'] as $line) {
                    $qty = (int) $line['quantity'];
                    $sourceBatch = ProductBatch::withoutGlobalScope('branch')
                        ->where('id', (int) $line['source_batch_id'])
                        ->where('tenant_id', $tenantId)
                        ->where('branch_id', $fromBranchId)
                        ->lockForUpdate()
                        ->first();

                    if (!$sourceBatch) {
                        throw new Exception('Selected batch does not belong to the source branch.');
                    }

                    if ($sourceBatch->stock_quantity < $qty) {
                        $prodName = $sourceBatch->product?->brand_name ?? 'Item';
                        throw new Exception("Insufficient stock for '{$prodName}' (Batch {$sourceBatch->batch_number}): Available {$sourceBatch->stock_quantity}, Requested {$qty}.");
                    }

                    // 1. Deduct from Source Branch batch
                    $sourceBatch->stock_quantity -= $qty;
                    $sourceBatch->save();

                    // 2. If instant transfer, immediately credit Destination Branch batch (Internal GRN)
                    $destBatchId = null;
                    if ($isInstantReceive) {
                        $destBatch = $this->creditDestinationBranchBatch($tenantId, $toBranchId, $sourceBatch, $qty);
                        $destBatchId = $destBatch->id;
                    }

                    $unitCost = (float) $sourceBatch->purchase_cost;
                    $unitRetail = (float) $sourceBatch->selling_price;

                    StockTransferItem::create([
                        'tenant_id' => $tenantId,
                        'stock_transfer_id' => $transfer->id,
                        'product_id' => $sourceBatch->product_id,
                        'source_batch_id' => $sourceBatch->id,
                        'dest_batch_id' => $destBatchId,
                        'batch_number' => $sourceBatch->batch_number,
                        'expiry_date' => $sourceBatch->expiry_date,
                        'quantity' => $qty,
                        'unit_cost_snapshot' => $unitCost,
                        'unit_retail_snapshot' => $unitRetail,
                    ]);

                    $totalItems++;
                    $totalQty += $qty;
                    $totalRefCost += ($qty * $unitCost);
                }

                $transfer->update([
                    'total_items' => $totalItems,
                    'total_quantity' => $totalQty,
                    'reference_cost_value' => round($totalRefCost, 2),
                ]);

                return $transfer;
            });

            $modeLabel = $transfer->status === 'completed'
                ? 'completed and stock levels updated at both branches'
                : 'dispatched (In Transit) — awaiting destination branch receipt';

            return redirect()->route('transfers.show', $transfer->id)
                ->with('success', "Internal Stock Transfer {$transfer->transfer_number} {$modeLabel}.");
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * View printable Internal Stock Transfer Voucher / Internal GRN.
     */
    public function show(StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if ($user->isLockedToBranch()) {
            $myBranchId = (int) $user->activeBranchId();
            if ((int) $stockTransfer->from_branch_id !== $myBranchId && (int) $stockTransfer->to_branch_id !== $myBranchId) {
                abort(403, 'You can only view stock transfers involving your assigned branch.');
            }
        }

        $stockTransfer->load(['fromBranch', 'toBranch', 'creator', 'receiver', 'items.product']);

        return view('transfers.show', compact('stockTransfer'));
    }

    /**
     * Confirm Receipt (Internal GRN) at Destination Branch for an In-Transit transfer.
     */
    public function receive(StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;

        if ($user->isLockedToBranch() && (int) $stockTransfer->to_branch_id !== (int) $user->activeBranchId()) {
            abort(403, 'Only the destination branch staff or Shop Admin can confirm receipt.');
        }

        if ($stockTransfer->status !== 'in_transit') {
            return back()->with('error', 'Only In-Transit transfers can be received.');
        }

        DB::transaction(function () use ($stockTransfer, $user, $tenantId) {
            $lockedTransfer = StockTransfer::where('id', $stockTransfer->id)->lockForUpdate()->firstOrFail();
            if ($lockedTransfer->status !== 'in_transit') {
                return;
            }

            $lockedTransfer->load('items.sourceBatch');

            foreach ($lockedTransfer->items as $item) {
                $destBatch = $this->creditDestinationBranchBatch(
                    $tenantId,
                    (int) $lockedTransfer->to_branch_id,
                    $item->sourceBatch,
                    (int) $item->quantity,
                    $item
                );
                $item->dest_batch_id = $destBatch->id;
                $item->save();
            }

            $lockedTransfer->update([
                'status' => 'completed',
                'received_by' => $user->id,
                'received_at' => now(),
            ]);
        });

        return back()->with('success', "Internal GRN Receipt confirmed for {$stockTransfer->transfer_number}. Destination branch stock updated.");
    }

    /**
     * Cancel an In-Transit transfer and restore stock back to Source Branch.
     */
    public function cancel(StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if ($user->isLockedToBranch() && (int) $stockTransfer->from_branch_id !== (int) $user->activeBranchId()) {
            abort(403, 'Only the dispatching branch or Shop Admin can cancel this transfer.');
        }

        if ($stockTransfer->status !== 'in_transit') {
            return back()->with('error', 'Only In-Transit transfers can be cancelled.');
        }

        DB::transaction(function () use ($stockTransfer) {
            $lockedTransfer = StockTransfer::where('id', $stockTransfer->id)->lockForUpdate()->firstOrFail();
            if ($lockedTransfer->status !== 'in_transit') {
                return;
            }

            foreach ($lockedTransfer->items as $item) {
                if ($item->source_batch_id) {
                    $srcBatch = ProductBatch::withoutGlobalScope('branch')
                        ->where('id', $item->source_batch_id)
                        ->lockForUpdate()
                        ->first();
                    if ($srcBatch) {
                        $srcBatch->stock_quantity += (int) $item->quantity;
                        $srcBatch->save();
                    }
                }
            }

            $lockedTransfer->update(['status' => 'cancelled']);
        });

        return back()->with('success', "Transfer {$stockTransfer->transfer_number} cancelled and stock returned to {$stockTransfer->fromBranch->name}.");
    }

    /**
     * Credit destination branch's matching ProductBatch (create if new in destination branch, or increment stock).
     */
    protected function creditDestinationBranchBatch(
        int $tenantId,
        int $toBranchId,
        ?ProductBatch $sourceBatch,
        int $qty,
        ?StockTransferItem $fallbackItem = null
    ): ProductBatch {
        $productId = $sourceBatch ? $sourceBatch->product_id : $fallbackItem->product_id;
        $batchNumber = $sourceBatch ? $sourceBatch->batch_number : $fallbackItem->batch_number;
        $expiryDate = $sourceBatch ? $sourceBatch->expiry_date : $fallbackItem->expiry_date;
        $purchaseCost = $sourceBatch ? $sourceBatch->purchase_cost : $fallbackItem->unit_cost_snapshot;
        $sellingPrice = $sourceBatch ? $sourceBatch->selling_price : $fallbackItem->unit_retail_snapshot;

        $destBatch = ProductBatch::withoutGlobalScope('branch')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $toBranchId)
            ->where('product_id', $productId)
            ->where('batch_number', $batchNumber)
            ->lockForUpdate()
            ->first();

        if ($destBatch) {
            $destBatch->stock_quantity += $qty;
            $destBatch->save();
            return $destBatch;
        }

        return ProductBatch::withoutGlobalScope('branch')->create([
            'tenant_id' => $tenantId,
            'branch_id' => $toBranchId,
            'product_id' => $productId,
            'supplier_id' => $sourceBatch?->supplier_id,
            'batch_number' => $batchNumber,
            'mfg_date' => $sourceBatch?->mfg_date,
            'expiry_date' => $expiryDate,
            'purchase_cost' => $purchaseCost,
            'selling_price' => $sellingPrice,
            'stock_quantity' => $qty,
        ]);
    }
}
