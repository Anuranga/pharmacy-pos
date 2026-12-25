<?php

namespace App\Http\Controllers;

use App\Models\Branch;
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
     * Monitor all Inter-Branch Stock Transfers (Internal GRNs) with Approval Workflow.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        if (!$user->tenant_id) {
            return redirect()->route('super-admin.tenants.index')
                ->with('error', 'Please log in with a Pharmacy Shop account to access Inter-Branch Stock Transfers.');
        }

        if (!$user->hasPermission('view_stock_transfers') && !$user->hasPermission('create_stock_transfers')) {
            abort(403, 'You do not have permission to view Inter-Branch Stock Transfers.');
        }

        $tenantId = (int) $user->tenant_id;
        Branch::ensureMainBranchForTenant($tenantId);

        $branches = Branch::orderByDesc('is_main')->orderBy('name')->get();
        $lockedBranchId = $user->isLockedToBranch() ? $user->activeBranchId() : null;

        $baseQuery = StockTransfer::query();

        if ($lockedBranchId) {
            $baseQuery->where(function ($q) use ($lockedBranchId) {
                $q->where('from_branch_id', $lockedBranchId)
                  ->orWhere('to_branch_id', $lockedBranchId);
            });
        } elseif ($user->activeBranchId()) {
            $activeId = $user->activeBranchId();
            if (!$request->filled('from_branch_id') && !$request->filled('to_branch_id')) {
                $baseQuery->where(function ($q) use ($activeId) {
                    $q->where('from_branch_id', $activeId)
                      ->orWhere('to_branch_id', $activeId);
                });
            }
        }

        if ($request->filled('from_branch_id')) {
            $baseQuery->where('from_branch_id', (int) $request->from_branch_id);
        }
        if ($request->filled('to_branch_id')) {
            $baseQuery->where('to_branch_id', (int) $request->to_branch_id);
        }
        if ($request->filled('status')) {
            $baseQuery->where('status', $request->status);
        }
        if ($request->filled('start_date')) {
            $baseQuery->whereDate('transfer_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $baseQuery->whereDate('transfer_date', '<=', $request->end_date);
        }

        // Pure aggregate query without ORDER BY (avoids MySQL ONLY_FULL_GROUP_BY error 1140)
        $statsAgg = (clone $baseQuery)
            ->reorder()
            ->selectRaw("
                COUNT(*) as total_transfers,
                COALESCE(SUM(CASE WHEN status = 'pending_approval' THEN 1 ELSE 0 END), 0) as pending_count,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) as completed_count,
                COALESCE(SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END), 0) as rejected_count,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN total_quantity ELSE 0 END), 0) as total_units_moved,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN reference_cost_value ELSE 0 END), 0) as total_ref_value
            ")
            ->first();

        $stats = [
            'total_transfers' => (int) ($statsAgg->total_transfers ?? 0),
            'pending_count' => (int) ($statsAgg->pending_count ?? 0),
            'completed_count' => (int) ($statsAgg->completed_count ?? 0),
            'rejected_count' => (int) ($statsAgg->rejected_count ?? 0),
            'total_units_moved' => (int) ($statsAgg->total_units_moved ?? 0),
            'total_ref_value' => (float) ($statsAgg->total_ref_value ?? 0),
        ];

        $transfers = (clone $baseQuery)
            ->with(['fromBranch', 'toBranch', 'creator', 'approver', 'rejector', 'receiver'])
            ->orderByDesc('transfer_date')
            ->orderByDesc('id')
            ->paginate(20);

        return view('transfers.index', compact('transfers', 'branches', 'stats', 'lockedBranchId'));
    }

    /**
     * Show Inter-Branch Stock Transfer (Internal GRN) request form.
     */
    public function create()
    {
        $user = Auth::user();
        if (!$user->tenant_id) {
            return redirect()->route('super-admin.tenants.index')
                ->with('error', 'Please log in with a Pharmacy Shop account to create Inter-Branch Stock Transfers.');
        }

        if (!$user->hasPermission('create_stock_transfers')) {
            abort(403, 'You do not have permission to create Inter-Branch Stock Transfers.');
        }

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
     * Submit an Inter-Branch Stock Transfer Request (status = pending_approval).
     * Does NOT adjust stock until an authorized approver approves the transfer!
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        if (!$user->hasPermission('create_stock_transfers')) {
            abort(403, 'You do not have permission to create Inter-Branch Stock Transfers.');
        }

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
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.source_batch_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        try {
            $transfer = DB::transaction(function () use ($validated, $user, $tenantId) {
                $fromBranchId = (int) $validated['from_branch_id'];
                $toBranchId = (int) $validated['to_branch_id'];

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
                    'status' => 'pending_approval',
                    'total_items' => 0,
                    'total_quantity' => 0,
                    'reference_cost_value' => 0,
                    'notes' => $validated['notes'] ?? null,
                    'created_by' => $user->id,
                ]);

                $totals = $this->syncTransferItems($transfer, $tenantId, $fromBranchId, $validated['items']);

                $transfer->update($totals);

                return $transfer;
            });

            return redirect()->route('transfers.show', $transfer->id)
                ->with('success', "Transfer request {$transfer->transfer_number} submitted for approval. Stock will update only after approval.");
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Show Edit form for a Pending Approval transfer.
     */
    public function edit(StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if (!$user->hasPermission('edit_stock_transfers')) {
            abort(403, 'You do not have permission to edit Inter-Branch Stock Transfers.');
        }

        if ($stockTransfer->status !== 'pending_approval') {
            return redirect()->route('transfers.show', $stockTransfer->id)
                ->with('error', 'Only Pending Approval transfers can be edited.');
        }

        if ($user->isLockedToBranch() && (int) $stockTransfer->from_branch_id !== (int) $user->activeBranchId()) {
            abort(403, 'You can only edit pending transfers dispatched from your assigned branch.');
        }

        $stockTransfer->load(['fromBranch', 'toBranch', 'items.product', 'items.sourceBatch']);

        $branches = Branch::where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get();

        $lockedBranchId = $user->isLockedToBranch() ? $user->activeBranchId() : null;

        return view('transfers.edit', compact('stockTransfer', 'branches', 'lockedBranchId'));
    }

    /**
     * Update a Pending Approval transfer (before approval).
     */
    public function update(Request $request, StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if (!$user->hasPermission('edit_stock_transfers')) {
            abort(403, 'You do not have permission to edit Inter-Branch Stock Transfers.');
        }

        if ($stockTransfer->status !== 'pending_approval') {
            return redirect()->route('transfers.show', $stockTransfer->id)
                ->with('error', 'Only Pending Approval transfers can be edited.');
        }

        $tenantId = (int) $user->tenant_id;

        if ($user->isLockedToBranch()) {
            if ((int) $stockTransfer->from_branch_id !== (int) $user->activeBranchId()) {
                abort(403, 'You can only edit pending transfers dispatched from your assigned branch.');
            }
            $request->merge(['from_branch_id' => $stockTransfer->from_branch_id]);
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
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.source_batch_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        try {
            DB::transaction(function () use ($stockTransfer, $validated, $user, $tenantId) {
                $lockedTransfer = StockTransfer::where('id', $stockTransfer->id)->lockForUpdate()->firstOrFail();
                if ($lockedTransfer->status !== 'pending_approval') {
                    throw new Exception('This transfer is no longer pending approval and cannot be edited.');
                }

                $fromBranchId = (int) $validated['from_branch_id'];
                $toBranchId = (int) $validated['to_branch_id'];

                $lockedTransfer->items()->delete();

                $totals = $this->syncTransferItems($lockedTransfer, $tenantId, $fromBranchId, $validated['items']);

                $lockedTransfer->update(array_merge($totals, [
                    'from_branch_id' => $fromBranchId,
                    'to_branch_id' => $toBranchId,
                    'transfer_date' => $validated['transfer_date'],
                    'notes' => $validated['notes'] ?? null,
                    'updated_by' => $user->id,
                ]));
            });

            return redirect()->route('transfers.show', $stockTransfer->id)
                ->with('success', "Pending transfer {$stockTransfer->transfer_number} updated successfully.");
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
        if (!$user->hasPermission('view_stock_transfers') && !$user->hasPermission('create_stock_transfers')) {
            abort(403, 'You do not have permission to view Inter-Branch Stock Transfers.');
        }

        if ($user->isLockedToBranch()) {
            $myBranchId = (int) $user->activeBranchId();
            if ((int) $stockTransfer->from_branch_id !== $myBranchId && (int) $stockTransfer->to_branch_id !== $myBranchId) {
                abort(403, 'You can only view stock transfers involving your assigned branch.');
            }
        }

        $stockTransfer->load(['fromBranch', 'toBranch', 'creator', 'approver', 'rejector', 'receiver', 'updater', 'items.product']);

        return view('transfers.show', compact('stockTransfer'));
    }

    /**
     * Approve a Pending Stock Transfer:
     * Atomically verifies source stock, deducts from source branch, credits destination branch, and marks Completed.
     */
    public function approve(StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if (!$user->hasPermission('approve_stock_transfers')) {
            abort(403, 'You do not have permission to approve Inter-Branch Stock Transfers.');
        }

        $tenantId = (int) $user->tenant_id;

        if ($user->isLockedToBranch()) {
            $myBranchId = (int) $user->activeBranchId();
            if ((int) $stockTransfer->from_branch_id !== $myBranchId && (int) $stockTransfer->to_branch_id !== $myBranchId) {
                abort(403, 'You can only approve stock transfers involving your assigned branch.');
            }
        }

        if ($stockTransfer->status !== 'pending_approval') {
            return back()->with('error', 'Only Pending Approval transfers can be approved.');
        }

        try {
            DB::transaction(function () use ($stockTransfer, $user, $tenantId) {
                $lockedTransfer = StockTransfer::where('id', $stockTransfer->id)->lockForUpdate()->firstOrFail();
                if ($lockedTransfer->status !== 'pending_approval') {
                    throw new Exception('This transfer has already been processed.');
                }

                $lockedTransfer->load('items.product');

                foreach ($lockedTransfer->items as $item) {
                    $qty = (int) $item->quantity;

                    $sourceBatch = ProductBatch::withoutGlobalScope('branch')
                        ->where('id', (int) $item->source_batch_id)
                        ->where('tenant_id', $tenantId)
                        ->where('branch_id', (int) $lockedTransfer->from_branch_id)
                        ->lockForUpdate()
                        ->first();

                    if (!$sourceBatch) {
                        $prodName = $item->product?->brand_name ?? 'Item';
                        throw new Exception("Source batch {$item->batch_number} for '{$prodName}' no longer exists in {$lockedTransfer->fromBranch?->name}.");
                    }

                    if ($sourceBatch->stock_quantity < $qty) {
                        $prodName = $item->product?->brand_name ?? 'Item';
                        throw new Exception("Cannot approve: Insufficient stock for '{$prodName}' (Batch {$sourceBatch->batch_number}) at {$lockedTransfer->fromBranch?->name}. Available: {$sourceBatch->stock_quantity}, Requested: {$qty}.");
                    }

                    // 1. Deduct from Source Branch
                    $sourceBatch->stock_quantity -= $qty;
                    $sourceBatch->save();

                    // 2. Credit Destination Branch (Internal GRN)
                    $destBatch = $this->creditDestinationBranchBatch(
                        $tenantId,
                        (int) $lockedTransfer->to_branch_id,
                        $sourceBatch,
                        $qty,
                        $item
                    );

                    $item->dest_batch_id = $destBatch->id;
                    $item->save();
                }

                $lockedTransfer->update([
                    'status' => 'completed',
                    'approved_by' => $user->id,
                    'approved_at' => now(),
                    'received_by' => $user->id,
                    'received_at' => now(),
                ]);
            });

            return back()->with('success', "Transfer {$stockTransfer->transfer_number} APPROVED! Stock levels updated at both branches.");
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Reject a Pending Stock Transfer (zero stock impact, records rejection reason & approver).
     */
    public function reject(Request $request, StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if (!$user->hasPermission('reject_stock_transfers')) {
            abort(403, 'You do not have permission to reject Inter-Branch Stock Transfers.');
        }

        if ($user->isLockedToBranch()) {
            $myBranchId = (int) $user->activeBranchId();
            if ((int) $stockTransfer->from_branch_id !== $myBranchId && (int) $stockTransfer->to_branch_id !== $myBranchId) {
                abort(403, 'You can only reject stock transfers involving your assigned branch.');
            }
        }

        if ($stockTransfer->status !== 'pending_approval') {
            return back()->with('error', 'Only Pending Approval transfers can be rejected.');
        }

        $validated = $request->validate([
            'rejection_reason' => 'nullable|string|max:500',
        ]);

        $stockTransfer->update([
            'status' => 'rejected',
            'rejected_by' => $user->id,
            'rejected_at' => now(),
            'rejection_reason' => !empty($validated['rejection_reason']) ? trim($validated['rejection_reason']) : 'Rejected by reviewer',
        ]);

        return back()->with('success', "Transfer {$stockTransfer->transfer_number} has been REJECTED. No stock levels were modified.");
    }

    /**
     * Confirm Receipt for legacy In-Transit transfers.
     */
    public function receive(StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if (!$user->hasPermission('approve_stock_transfers')) {
            abort(403, 'You do not have permission to confirm receipt of Inter-Branch Stock Transfers.');
        }

        $tenantId = (int) $user->tenant_id;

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
                'approved_by' => $user->id,
                'approved_at' => now(),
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
        if (!$user->hasPermission('reject_stock_transfers')) {
            abort(403, 'You do not have permission to cancel Inter-Branch Stock Transfers.');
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
     * Validate and save transfer line items without deducting stock (stock moves only on approval).
     */
    protected function syncTransferItems(StockTransfer $transfer, int $tenantId, int $fromBranchId, array $items): array
    {
        $totalQty = 0;
        $totalItems = 0;
        $totalRefCost = 0.0;

        foreach ($items as $line) {
            $qty = (int) $line['quantity'];
            $sourceBatch = ProductBatch::withoutGlobalScope('branch')
                ->where('id', (int) $line['source_batch_id'])
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $fromBranchId)
                ->first();

            if (!$sourceBatch) {
                throw new Exception('One of the selected batches does not belong to the source branch.');
            }

            if ($sourceBatch->stock_quantity < $qty) {
                $prodName = $sourceBatch->product?->brand_name ?? 'Item';
                throw new Exception("Insufficient stock for '{$prodName}' (Batch {$sourceBatch->batch_number}): Available {$sourceBatch->stock_quantity}, Requested {$qty}.");
            }

            $unitCost = (float) $sourceBatch->purchase_cost;
            $unitRetail = (float) $sourceBatch->selling_price;

            StockTransferItem::create([
                'tenant_id' => $tenantId,
                'stock_transfer_id' => $transfer->id,
                'product_id' => $sourceBatch->product_id,
                'source_batch_id' => $sourceBatch->id,
                'dest_batch_id' => null,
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

        return [
            'total_items' => $totalItems,
            'total_quantity' => $totalQty,
            'reference_cost_value' => round($totalRefCost, 2),
        ];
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
