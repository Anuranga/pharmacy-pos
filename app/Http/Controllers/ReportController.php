<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerExtraPayment;
use App\Models\CustomerSettlement;
use App\Models\Grn;
use App\Models\GrnItem;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\LedgerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    protected LedgerService $ledgerService;

    public function __construct(LedgerService $ledgerService)
    {
        $this->ledgerService = $ledgerService;
    }

    /**
     * Reports Dashboard Hub.
     */
    public function index()
    {
        return view('reports.index');
    }

    /**
     * 1. Customer vs Transaction
     * Drill down into sales invoices and payment modes per customer.
     */
    public function customerVsTransaction(Request $request)
    {
        $customers = Customer::orderBy('name')->get();
        $rawCustomerId = $request->get('customer_id');
        $selectedCustomer = $rawCustomerId ? $customers->firstWhere('id', (int) $rawCustomerId) : null;
        $selectedCustomerId = $selectedCustomer?->id;

        $baseQuery = Sale::query();

        if ($selectedCustomerId) {
            $baseQuery->where('customer_id', $selectedCustomerId);
        }

        if ($request->filled('start_date')) {
            $baseQuery->where('created_at', '>=', Carbon::parse($request->start_date)->startOfDay());
        }

        if ($request->filled('end_date')) {
            $baseQuery->where('created_at', '<=', Carbon::parse($request->end_date)->endOfDay());
        }

        if ($request->filled('payment_type')) {
            $baseQuery->where('payment_type', $request->payment_type);
        }

        $agg = (clone $baseQuery)
            ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(grand_total), 0) as total_sales, COALESCE(SUM(amount_paid), 0) as total_paid, COALESCE(SUM(balance_due), 0) as total_due')
            ->first();

        $summary = [
            'total_sales' => (float) ($agg->total_sales ?? 0),
            'total_paid' => (float) ($agg->total_paid ?? 0),
            'total_due' => (float) ($agg->total_due ?? 0),
            'count' => (int) ($agg->total_count ?? 0),
        ];

        $sortBy = $request->get('sort_by', 'date');
        $sortDir = strtolower((string) $request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $salesQuery = $baseQuery->with(['customer', 'cashier']);
        if ($sortBy === 'customer') {
            $salesQuery->leftJoin('customers', 'sales.customer_id', '=', 'customers.id')
                ->orderByRaw("COALESCE(customers.name, 'Walk-in Customer') {$sortDir}")
                ->select('sales.*');
        } elseif ($sortBy === 'amount') {
            $salesQuery->orderBy('sales.grand_total', $sortDir);
        } elseif ($sortBy === 'balance') {
            $salesQuery->orderBy('sales.balance_due', $sortDir);
        } else {
            $salesQuery->orderBy('sales.created_at', $sortDir);
        }

        $sales = $salesQuery->paginate(20);

        return view('reports.customer_vs_transaction', compact('sales', 'customers', 'selectedCustomerId', 'summary'));
    }

    /**
     * 2. Supplier vs Transaction
     * Comprehensive view of GRNs, purchase orders, and payment records.
     */
    public function supplierVsTransaction(Request $request)
    {
        $suppliers = Supplier::orderBy('name')->get();
        $rawSupplierId = $request->get('supplier_id');
        $selectedSupplier = $rawSupplierId ? $suppliers->firstWhere('id', (int) $rawSupplierId) : null;
        $selectedSupplierId = $selectedSupplier?->id;

        $sortBy = $request->get('sort_by', 'date');
        $sortDir = strtolower((string) $request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $grnQuery = Grn::with(['supplier', 'receiver']);
        $paymentQuery = SupplierPayment::with(['supplier', 'grn', 'recorder']);

        if ($selectedSupplierId) {
            $grnQuery->where('grns.supplier_id', $selectedSupplierId);
            $paymentQuery->where('supplier_payments.supplier_id', $selectedSupplierId);
        }

        if ($request->filled('start_date')) {
            $grnQuery->whereDate('grns.invoice_date', '>=', $request->start_date);
            $paymentQuery->whereDate('supplier_payments.payment_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $grnQuery->whereDate('grns.invoice_date', '<=', $request->end_date);
            $paymentQuery->whereDate('supplier_payments.payment_date', '<=', $request->end_date);
        }

        if ($sortBy === 'supplier') {
            $grnQuery->leftJoin('suppliers', 'grns.supplier_id', '=', 'suppliers.id')
                ->orderBy('suppliers.name', $sortDir)->select('grns.*');
            $paymentQuery->leftJoin('suppliers', 'supplier_payments.supplier_id', '=', 'suppliers.id')
                ->orderBy('suppliers.name', $sortDir)->select('supplier_payments.*');
        } elseif ($sortBy === 'amount') {
            $grnQuery->orderBy('grns.total_amount', $sortDir);
            $paymentQuery->orderBy('supplier_payments.amount_paid', $sortDir);
        } else {
            $grnQuery->orderBy('grns.invoice_date', $sortDir)->orderBy('grns.id', $sortDir);
            $paymentQuery->orderBy('supplier_payments.payment_date', $sortDir)->orderBy('supplier_payments.id', $sortDir);
        }

        $grns = $grnQuery->paginate(15, ['*'], 'grn_page');
        $payments = $paymentQuery->paginate(15, ['*'], 'payment_page');

        return view('reports.supplier_vs_transaction', compact('suppliers', 'selectedSupplier', 'selectedSupplierId', 'grns', 'payments'));
    }

    /**
     * 3. Customer A/R Aging
     * Accounts Receivable breakdown (0-30, 31-60, 61-90, 90+ days overdue).
     */
    public function customerAging(Request $request)
    {
        $agingData = $this->ledgerService->getCustomerAging();
        return view('reports.customer_aging', compact('agingData'));
    }

    /**
     * 4. Customer Balance Summary
     * Consolidated balances of all registered debtor accounts.
     */
    public function customerBalanceSummary(Request $request)
    {
        $sortBy = $request->get('sort_by', 'name');
        $sortDir = strtolower((string) $request->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = Customer::query();

        if ($request->get('filter') === 'debt_only') {
            $query->where('current_debt_balance', '>', 0);
        }

        $sortMap = [
            'name' => 'name',
            'debt' => 'current_debt_balance',
            'limit' => 'credit_limit',
            'date' => 'created_at',
        ];
        $query->orderBy($sortMap[$sortBy] ?? 'name', $sortDir);

        $customers = $query->paginate(25);
        $totalDebt = Customer::sum('current_debt_balance');
        $totalLimit = Customer::sum('credit_limit');

        return view('reports.customer_balance_summary', compact('customers', 'totalDebt', 'totalLimit'));
    }

    /**
     * 5. Sales by Customer
     * Revenue contribution rankings and transaction volumes.
     */
    public function salesByCustomer(Request $request)
    {
        $startDate = $request->get('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->get('end_date', now()->toDateString());
        $startDateTime = Carbon::parse($startDate)->startOfDay();
        $endDateTime = Carbon::parse($endDate)->endOfDay();

        $sortBy = $request->get('sort_by', 'revenue');
        $sortDir = strtolower((string) $request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $salesOrderMap = [
            'revenue' => 'total_revenue',
            'name' => 'customers.name',
            'invoices' => 'total_invoices',
            'avg' => 'avg_order_value',
        ];

        $customerSales = Customer::select('customers.id', 'customers.name', 'customers.phone', 'customers.current_debt_balance')
            ->join('sales', 'customers.id', '=', 'sales.customer_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.created_at', [$startDateTime, $endDateTime])
            ->groupBy('customers.id', 'customers.name', 'customers.phone', 'customers.current_debt_balance')
            ->selectRaw('COUNT(sales.id) as total_invoices')
            ->selectRaw('SUM(sales.grand_total) as total_revenue')
            ->selectRaw('AVG(sales.grand_total) as avg_order_value')
            ->orderBy($salesOrderMap[$sortBy] ?? 'total_revenue', $sortDir)
            ->get();

        $walkinSales = Sale::whereNull('customer_id')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDateTime, $endDateTime])
            ->selectRaw('COUNT(id) as total_invoices')
            ->selectRaw('SUM(grand_total) as total_revenue')
            ->first();

        return view('reports.sales_by_customer', compact('customerSales', 'walkinSales', 'startDate', 'endDate'));
    }

    /**
     * 6. Customer Extra Payments
     * Track advance deposits and unallocated credit balances.
     */
    public function customerExtraPayments(Request $request)
    {
        $sortBy = $request->get('sort_by', 'date');
        $sortDir = strtolower((string) $request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = CustomerExtraPayment::with('customer');

        if ($request->filled('start_date')) {
            $query->whereDate('customer_extra_payments.payment_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('customer_extra_payments.payment_date', '<=', $request->end_date);
        }

        $totalExtra = (clone $query)->sum('customer_extra_payments.amount');

        if ($sortBy === 'name') {
            $query->leftJoin('customers', 'customer_extra_payments.customer_id', '=', 'customers.id')
                ->orderBy('customers.name', $sortDir)
                ->select('customer_extra_payments.*');
        } elseif ($sortBy === 'amount') {
            $query->orderBy('customer_extra_payments.amount', $sortDir);
        } else {
            $query->orderBy('customer_extra_payments.payment_date', $sortDir)
                ->orderBy('customer_extra_payments.id', $sortDir);
        }

        $extraPayments = $query->paginate(20);

        return view('reports.customer_extra_payments', compact('extraPayments', 'totalExtra'));
    }

    /**
     * 7. Patient Rx History
     * Regulatory tracking of prescription-only and controlled drug sales by patient/doctor.
     */
    public function patientRxHistory(Request $request)
    {
        $sortBy = $request->get('sort_by', 'date');
        $sortDir = strtolower((string) $request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = Prescription::with(['sale.customer', 'sale.cashier', 'sale.items.product']);

        if ($request->filled('doctor_name')) {
            $query->where('doctor_name', 'like', "%{$request->doctor_name}%");
        }

        if ($request->filled('patient_name')) {
            $query->where('patient_name', 'like', "%{$request->patient_name}%");
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $rxSortMap = [
            'date' => 'created_at',
            'patient' => 'patient_name',
            'doctor' => 'doctor_name',
        ];
        $query->orderBy($rxSortMap[$sortBy] ?? 'created_at', $sortDir);

        $prescriptions = $query->paginate(20);

        return view('reports.patient_rx_history', compact('prescriptions'));
    }

    /**
     * 8. Inventory Valuation
     * Real-time stock asset value calculated using purchase cost vs. projected retail revenue.
     */
    public function inventoryValuation(Request $request)
    {
        $agg = ProductBatch::where('stock_quantity', '>', 0)
            ->selectRaw('COALESCE(SUM(stock_quantity), 0) as total_units, COALESCE(SUM(stock_quantity * purchase_cost), 0) as total_cost, COALESCE(SUM(stock_quantity * selling_price), 0) as total_retail')
            ->first();

        $totalStockUnits = (int) ($agg->total_units ?? 0);
        $totalCostValuation = round((float) ($agg->total_cost ?? 0), 2);
        $totalRetailValuation = round((float) ($agg->total_retail ?? 0), 2);

        $sortBy = $request->get('sort_by', 'expiry');
        $sortDir = strtolower((string) $request->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $batchesQuery = ProductBatch::with(['product.category', 'supplier'])
            ->where('product_batches.stock_quantity', '>', 0);

        if ($sortBy === 'name') {
            $batchesQuery->join('products', 'product_batches.product_id', '=', 'products.id')
                ->orderBy('products.brand_name', $sortDir)
                ->select('product_batches.*');
        } elseif ($sortBy === 'stock') {
            $batchesQuery->orderBy('product_batches.stock_quantity', $sortDir);
        } elseif ($sortBy === 'value') {
            $batchesQuery->orderByRaw("(product_batches.stock_quantity * product_batches.selling_price) {$sortDir}");
        } else {
            $batchesQuery->orderBy('product_batches.expiry_date', $sortDir);
        }

        $batches = $batchesQuery->paginate(30);

        $projectedMargin = $totalRetailValuation - $totalCostValuation;
        $projectedMarginPercent = $totalRetailValuation > 0 ? ($projectedMargin / $totalRetailValuation) * 100 : 0;

        return view('reports.inventory_valuation', compact(
            'batches',
            'totalCostValuation',
            'totalRetailValuation',
            'totalStockUnits',
            'projectedMargin',
            'projectedMarginPercent'
        ));
    }

    /**
     * 9. FEFO Expiry Alerts
     * Filterable dashboard highlighting batches: Expired (Red), Critical <= 30 days (Orange), and Near Expiry <= 90 days (Yellow).
     */
    public function expiryAlerts(Request $request)
    {
        $today = now()->toDateString();
        $criticalLimit = now()->addDays(30)->toDateString();
        $nearLimit = now()->addDays(90)->toDateString();

        $filter = $request->get('filter', 'all_alerts'); // all_alerts, expired, critical, near

        $query = ProductBatch::with(['product.category', 'supplier'])
            ->where('stock_quantity', '>', 0);

        if ($filter === 'expired') {
            $query->where('expiry_date', '<=', $today);
        } elseif ($filter === 'critical') {
            $query->where('expiry_date', '>', $today)->where('expiry_date', '<=', $criticalLimit);
        } elseif ($filter === 'near') {
            $query->where('expiry_date', '>', $criticalLimit)->where('expiry_date', '<=', $nearLimit);
        } else {
            // all alerts: <= 90 days
            $query->where('expiry_date', '<=', $nearLimit);
        }

        $sortBy = $request->get('sort_by', 'expiry');
        $sortDir = strtolower((string) $request->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        if ($sortBy === 'name') {
            $query->join('products', 'product_batches.product_id', '=', 'products.id')
                ->orderBy('products.brand_name', $sortDir)
                ->select('product_batches.*');
        } elseif ($sortBy === 'stock') {
            $query->orderBy('product_batches.stock_quantity', $sortDir);
        } else {
            $query->orderBy('product_batches.expiry_date', $sortDir);
        }

        $batches = $query->paginate(25);

        $countRow = ProductBatch::where('stock_quantity', '>', 0)
            ->where('expiry_date', '<=', $nearLimit)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN expiry_date <= ? THEN 1 ELSE 0 END), 0) as expired_count,
                COALESCE(SUM(CASE WHEN expiry_date > ? AND expiry_date <= ? THEN 1 ELSE 0 END), 0) as critical_count,
                COALESCE(SUM(CASE WHEN expiry_date > ? AND expiry_date <= ? THEN 1 ELSE 0 END), 0) as near_count
            ", [$today, $today, $criticalLimit, $criticalLimit, $nearLimit])
            ->first();

        $counts = [
            'expired' => (int) ($countRow->expired_count ?? 0),
            'critical' => (int) ($countRow->critical_count ?? 0),
            'near' => (int) ($countRow->near_count ?? 0),
        ];

        return view('reports.expiry_alerts', compact('batches', 'counts', 'filter'));
    }

    /**
     * 10. Profit & Loss Statement
     * Net margin analysis factoring in sales revenue, cost of goods sold (COGS), discounts, and stock write-offs.
     */
    public function profitLoss(Request $request)
    {
        $startDate = $request->get('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->get('end_date', now()->toDateString());
        $startDateTime = Carbon::parse($startDate)->startOfDay();
        $endDateTime = Carbon::parse($endDate)->endOfDay();

        // Single SQL aggregate for Sales Revenue
        $salesAgg = Sale::where('status', 'completed')
            ->whereBetween('created_at', [$startDateTime, $endDateTime])
            ->selectRaw('COALESCE(SUM(subtotal), 0) as gross_sales, COALESCE(SUM(discount_amount), 0) as total_discounts, COALESCE(SUM(tax_amount), 0) as total_tax, COALESCE(SUM(grand_total), 0) as net_revenue')
            ->first();

        $grossSales = (float) ($salesAgg->gross_sales ?? 0);
        $totalDiscounts = (float) ($salesAgg->total_discounts ?? 0);
        $totalTax = (float) ($salesAgg->total_tax ?? 0);
        $netSalesRevenue = (float) ($salesAgg->net_revenue ?? 0);

        // Single SQL aggregate for Cost of Goods Sold (COGS)
        $totalCogs = (float) SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.created_at', [$startDateTime, $endDateTime])
            ->selectRaw('COALESCE(SUM(sale_items.quantity * sale_items.cost_price), 0) as total_cogs')
            ->value('total_cogs');

        // Stock Write-Offs (Damage, Expiry, Breakage)
        $writeOffs = StockAdjustment::whereBetween('created_at', [$startDateTime, $endDateTime])
            ->whereIn('reason', ['Damage', 'Expiry', 'Breakage'])
            ->with('batch')
            ->get();

        $totalWriteOffLoss = (float) $writeOffs->sum(function ($adj) {
            $lossQty = max(0, $adj->previous_quantity - $adj->new_quantity);
            $cost = $adj->batch ? (float) $adj->batch->purchase_cost : 0.0;
            return $lossQty * $cost;
        });

        $grossProfit = $netSalesRevenue - $totalCogs;
        $netMargin = $grossProfit - $totalWriteOffLoss;
        $netMarginPercent = $netSalesRevenue > 0 ? ($netMargin / $netSalesRevenue) * 100 : 0;

        return view('reports.profit_loss', compact(
            'startDate',
            'endDate',
            'grossSales',
            'totalDiscounts',
            'totalTax',
            'netSalesRevenue',
            'totalCogs',
            'totalWriteOffLoss',
            'grossProfit',
            'netMargin',
            'netMarginPercent',
            'writeOffs'
        ));
    }

    /**
     * 11. EOD Z-Report
     * End-of-day register closure report reconciling system cash, card receipts,
     * credit sales, cash collections, and expected drawer totals.
     */
    public function eodZReport(Request $request)
    {
        $reportDate = $request->get('date', now()->toDateString());

        $sales = Sale::whereDate('created_at', $reportDate)
            ->where('status', 'completed')
            ->get();

        $cashSales = (float) $sales->where('payment_type', 'cash')->sum('amount_paid');
        $cardSales = (float) $sales->where('payment_type', 'card')->sum('amount_paid');
        $qrSales = (float) $sales->where('payment_type', 'qr')->sum('amount_paid');
        $creditSales = (float) $sales->where('payment_type', 'credit_lending')->sum('grand_total');
        $splitSalesCash = (float) $sales->where('payment_type', 'split')->sum('amount_paid');

        // Customer Debt Collections (Cash received at counter for past debts)
        $debtCollectionsCash = (float) CustomerSettlement::whereDate('date', $reportDate)
            ->where('payment_method', 'Cash')
            ->sum('amount_received');

        $debtCollectionsOther = (float) CustomerSettlement::whereDate('date', $reportDate)
            ->where('payment_method', '!=', 'Cash')
            ->sum('amount_received');

        $totalRegisterCash = $cashSales + $splitSalesCash + $debtCollectionsCash;
        $totalSystemGross = (float) $sales->sum('grand_total');

        $cashiers = Sale::whereDate('created_at', $reportDate)
            ->with('cashier')
            ->select('cashier_id', DB::raw('COUNT(*) as total_bills'), DB::raw('SUM(grand_total) as cashier_revenue'))
            ->groupBy('cashier_id')
            ->get();

        return view('reports.eod_z_report', compact(
            'reportDate',
            'sales',
            'cashSales',
            'cardSales',
            'qrSales',
            'creditSales',
            'splitSalesCash',
            'debtCollectionsCash',
            'debtCollectionsOther',
            'totalRegisterCash',
            'totalSystemGross',
            'cashiers'
        ));
    }

    /**
     * 12. Item Stock Movement & Date-Range Comparison Report
     * Displays initial stock on start_date, movements (GRN in, Sales out, Returns, Adjustments),
     * closing stock on end_date, and stock difference, with Category/Item filtering and PDF/Excel export.
     */
    public function itemStockMovement(Request $request)
    {
        $startDate = $request->get('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->get('end_date', now()->toDateString());
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $rawCategoryIds = array_merge(
            (array) $request->get('category_ids', []),
            $request->filled('category_id') ? [$request->get('category_id')] : []
        );
        $selectedCategoryIds = array_values(array_unique(array_map(
            'intval',
            array_filter($rawCategoryIds, fn($v) => is_numeric($v) && (int) $v > 0)
        )));
        $categoryId = $selectedCategoryIds[0] ?? null;

        $search = trim($request->get('q', ''));
        $selectedProductIds = array_values(array_unique(array_map(
            'intval',
            array_filter((array) $request->get('product_ids', []), fn($v) => is_numeric($v) && (int) $v > 0)
        )));

        $categories = Category::orderBy('name')->get();
        $allCatalogProducts = Product::select(['id', 'tenant_id', 'sku', 'barcode_sku', 'brand_name', 'generic_name', 'category_id', 'base_uom'])
            ->with('category:id,name')
            ->orderBy('brand_name')
            ->get();

        $productQuery = Product::with('category:id,name')
            ->withSum('batches as current_live_stock_sum', 'stock_quantity');

        if (!empty($selectedProductIds) && !empty($selectedCategoryIds)) {
            $productQuery->where(function ($q) use ($selectedCategoryIds, $selectedProductIds) {
                $q->whereIn('category_id', $selectedCategoryIds)
                  ->orWhereIn('id', $selectedProductIds);
            });
        } elseif (!empty($selectedProductIds)) {
            $productQuery->whereIn('id', $selectedProductIds);
        } else {
            if (!empty($selectedCategoryIds)) {
                $productQuery->whereIn('category_id', $selectedCategoryIds);
            }
            if (!empty($search)) {
                $productQuery->search($search);
            }
        }

        $products = $productQuery->orderBy('brand_name')->get();
        $pIds = $products->pluck('id');

        $startDateTime = Carbon::parse($startDate)->startOfDay();
        $endDateTime = Carbon::parse($endDate)->endOfDay();

        // 1. Movements WITHIN [startDate, endDate] (using withoutGlobalScopes since $pIds is already strictly tenant-scoped)
        $grnInPeriod = $pIds->isNotEmpty()
            ? GrnItem::withoutGlobalScopes()
                ->whereIn('product_id', $pIds)
                ->whereBetween('created_at', [$startDateTime, $endDateTime])
                ->select('product_id', DB::raw('SUM(quantity_received + free_bonus_qty) as qty'))
                ->groupBy('product_id')
                ->pluck('qty', 'product_id')
            : collect();

        $soldInPeriod = $pIds->isNotEmpty()
            ? SaleItem::withoutGlobalScopes()
                ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->whereIn('sale_items.product_id', $pIds)
                ->where('sales.status', 'completed')
                ->whereBetween('sales.created_at', [$startDateTime, $endDateTime])
                ->select('sale_items.product_id', DB::raw('SUM(sale_items.quantity) as qty'))
                ->groupBy('sale_items.product_id')
                ->pluck('qty', 'product_id')
            : collect();

        $custRetInPeriod = $pIds->isNotEmpty()
            ? SaleReturnItem::withoutGlobalScopes()
                ->whereIn('product_id', $pIds)
                ->where('restock_status', 'restocked')
                ->whereBetween('created_at', [$startDateTime, $endDateTime])
                ->select('product_id', DB::raw('SUM(quantity_returned) as qty'))
                ->groupBy('product_id')
                ->pluck('qty', 'product_id')
            : collect();

        $suppRetInPeriod = $pIds->isNotEmpty()
            ? PurchaseReturnItem::withoutGlobalScopes()
                ->whereIn('product_id', $pIds)
                ->whereBetween('created_at', [$startDateTime, $endDateTime])
                ->select('product_id', DB::raw('SUM(quantity_returned) as qty'))
                ->groupBy('product_id')
                ->pluck('qty', 'product_id')
            : collect();

        $adjInPeriod = $pIds->isNotEmpty()
            ? StockAdjustment::withoutGlobalScopes()
                ->whereIn('product_id', $pIds)
                ->whereBetween('created_at', [$startDateTime, $endDateTime])
                ->select('product_id', DB::raw('SUM(new_quantity - previous_quantity) as delta'))
                ->groupBy('product_id')
                ->pluck('delta', 'product_id')
            : collect();

        // 2. Movements AFTER endDate (only needed when endDate is strictly before today!)
        $hasMovementsAfterEndDate = ($pIds->isNotEmpty() && $endDate < now()->toDateString());

        $grnAfter = $hasMovementsAfterEndDate
            ? GrnItem::withoutGlobalScopes()
                ->whereIn('product_id', $pIds)
                ->where('created_at', '>', $endDateTime)
                ->select('product_id', DB::raw('SUM(quantity_received + free_bonus_qty) as qty'))
                ->groupBy('product_id')
                ->pluck('qty', 'product_id')
            : collect();

        $soldAfter = $hasMovementsAfterEndDate
            ? SaleItem::withoutGlobalScopes()
                ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->whereIn('sale_items.product_id', $pIds)
                ->where('sales.status', 'completed')
                ->where('sales.created_at', '>', $endDateTime)
                ->select('sale_items.product_id', DB::raw('SUM(sale_items.quantity) as qty'))
                ->groupBy('sale_items.product_id')
                ->pluck('qty', 'product_id')
            : collect();

        $custRetAfter = $hasMovementsAfterEndDate
            ? SaleReturnItem::withoutGlobalScopes()
                ->whereIn('product_id', $pIds)
                ->where('restock_status', 'restocked')
                ->where('created_at', '>', $endDateTime)
                ->select('product_id', DB::raw('SUM(quantity_returned) as qty'))
                ->groupBy('product_id')
                ->pluck('qty', 'product_id')
            : collect();

        $suppRetAfter = $hasMovementsAfterEndDate
            ? PurchaseReturnItem::withoutGlobalScopes()
                ->whereIn('product_id', $pIds)
                ->where('created_at', '>', $endDateTime)
                ->select('product_id', DB::raw('SUM(quantity_returned) as qty'))
                ->groupBy('product_id')
                ->pluck('qty', 'product_id')
            : collect();

        $adjAfter = $hasMovementsAfterEndDate
            ? StockAdjustment::withoutGlobalScopes()
                ->whereIn('product_id', $pIds)
                ->where('created_at', '>', $endDateTime)
                ->select('product_id', DB::raw('SUM(new_quantity - previous_quantity) as delta'))
                ->groupBy('product_id')
                ->pluck('delta', 'product_id')
            : collect();

        $reportRows = $products->map(function (Product $p) use (
            $grnInPeriod, $soldInPeriod, $custRetInPeriod, $suppRetInPeriod, $adjInPeriod,
            $grnAfter, $soldAfter, $custRetAfter, $suppRetAfter, $adjAfter
        ) {
            $currentLiveStock = (int) ($p->current_live_stock_sum ?? 0);

            $afterNetDelta = (int) ($grnAfter[$p->id] ?? 0)
                - (int) ($soldAfter[$p->id] ?? 0)
                + (int) ($custRetAfter[$p->id] ?? 0)
                - (int) ($suppRetAfter[$p->id] ?? 0)
                + (int) ($adjAfter[$p->id] ?? 0);

            // Stock at end of endDate
            $endStock = $currentLiveStock - $afterNetDelta;

            // Movements during [startDate, endDate]
            $grnAdded = (int) ($grnInPeriod[$p->id] ?? 0);
            $soldOut = (int) ($soldInPeriod[$p->id] ?? 0);
            $custReturned = (int) ($custRetInPeriod[$p->id] ?? 0);
            $suppReturned = (int) ($suppRetInPeriod[$p->id] ?? 0);
            $adjDelta = (int) ($adjInPeriod[$p->id] ?? 0);

            $netDifference = $grnAdded - $soldOut + $custReturned - $suppReturned + $adjDelta;

            // Initial / Opening Stock at start of startDate
            $startStock = $endStock - $netDifference;

            $unitCost = (float) $p->unit_cost_price;
            $unitRetail = (float) $p->unit_retail_price;
            $unitsPerPack = max(1, (int) ($p->units_per_pack ?? 1));

            return [
                'id' => $p->id,
                'sku' => $p->sku ?? '',
                'barcode_sku' => $p->barcode_sku ?? '',
                'brand_name' => $p->brand_name,
                'generic_name' => $p->generic_name ?? '—',
                'category_name' => $p->category?->name ?? 'General',
                'base_uom' => $p->base_uom ?? 'Unit',
                'units_per_pack' => $unitsPerPack,
                'created_at_ts' => $p->created_at ? $p->created_at->timestamp : 0,
                'unit_cost' => $unitCost,
                'unit_retail' => $unitRetail,
                'start_stock' => $startStock,
                'grn_in' => $grnAdded,
                'sold_out' => $soldOut,
                'returns_adj_net' => ($custReturned - $suppReturned + $adjDelta),
                'end_stock' => $endStock,
                'current_live_stock' => $currentLiveStock,
                'stock_difference' => $netDifference,
                'start_value_cost' => round($startStock * $unitCost, 2),
                'end_value_cost' => round($endStock * $unitCost, 2),
                'diff_value_cost' => round($netDifference * $unitCost, 2),
            ];
        });

        // Apply user-selected Order By sorting (Name Asc/Desc, Date Added, Stock, Sold, Value, etc.)
        $sortBy = $request->get('sort_by', 'brand_name');
        $sortDir = strtolower((string) $request->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSorts = [
            'brand_name', 'sku', 'category_name', 'created_at_ts',
            'start_stock', 'grn_in', 'sold_out', 'end_stock', 'stock_difference', 'end_value_cost',
        ];
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'brand_name';
        }

        $isStringSort = in_array($sortBy, ['brand_name', 'sku', 'category_name'], true);
        $reportRows = $sortDir === 'desc'
            ? $reportRows->sortByDesc(fn($row) => $isStringSort ? strtolower((string) $row[$sortBy]) : $row[$sortBy])->values()
            : $reportRows->sortBy(fn($row) => $isStringSort ? strtolower((string) $row[$sortBy]) : $row[$sortBy])->values();

        // Server-side CSV/Excel stream download if requested
        if ($request->get('export') === 'csv') {
            $filename = "Item_Stock_Movement_{$startDate}_to_{$endDate}.csv";
            $headers = [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ];

            $callback = function () use ($reportRows, $startDate, $endDate) {
                $out = fopen('php://output', 'w');
                // UTF-8 BOM for Excel compatibility
                fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
                fputcsv($out, [
                    'SKU Code',
                    'Barcode',
                    'Item / Medication Name',
                    'Category',
                    'UOM',
                    'Pack Size',
                    "Initial Stock ({$startDate})",
                    'GRN Received (+)',
                    'POS Sold (-)',
                    'Returns & Adjustments (+/-)',
                    "Closing Stock ({$endDate})",
                    'Stock Difference',
                    'Unit Cost (Rs.)',
                    'Retail Price (Rs.)',
                    "Closing Stock Value (Rs.)",
                ]);

                foreach ($reportRows as $r) {
                    fputcsv($out, [
                        $r['sku'],
                        $r['barcode_sku'],
                        $r['brand_name'],
                        $r['category_name'],
                        $r['base_uom'],
                        $r['units_per_pack'],
                        $r['start_stock'],
                        $r['grn_in'],
                        $r['sold_out'],
                        $r['returns_adj_net'],
                        $r['end_stock'],
                        ($r['stock_difference'] > 0 ? '+' : '') . $r['stock_difference'],
                        number_format($r['unit_cost'], 2, '.', ''),
                        number_format($r['unit_retail'], 2, '.', ''),
                        number_format($r['end_value_cost'], 2, '.', ''),
                    ]);
                }
                fclose($out);
            };

            return response()->stream($callback, 200, $headers);
        }

        $summary = [
            'items_count' => $reportRows->count(),
            'total_start_stock' => (int) $reportRows->sum('start_stock'),
            'total_grn_in' => (int) $reportRows->sum('grn_in'),
            'total_sold_out' => (int) $reportRows->sum('sold_out'),
            'total_returns_adj' => (int) $reportRows->sum('returns_adj_net'),
            'total_end_stock' => (int) $reportRows->sum('end_stock'),
            'total_difference' => (int) $reportRows->sum('stock_difference'),
            'total_start_value' => (float) $reportRows->sum('start_value_cost'),
            'total_end_value' => (float) $reportRows->sum('end_value_cost'),
        ];

        // Paginate report rows for fast DOM rendering while keeping full $reportRows for summary & Excel export
        $perPageInput = $request->get('per_page', 50);
        $perPage = ($perPageInput === 'all')
            ? max(1, $reportRows->count())
            : max(10, min(500, (int) $perPageInput ?: 50));

        $currentPage = \Illuminate\Pagination\Paginator::resolveCurrentPage('page');
        $currentPageItems = $reportRows->slice(($currentPage - 1) * $perPage, $perPage)->values();

        $paginatedRows = new \Illuminate\Pagination\LengthAwarePaginator(
            $currentPageItems,
            $reportRows->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('reports.item_stock_movement', compact(
            'reportRows',
            'paginatedRows',
            'perPageInput',
            'summary',
            'categories',
            'allCatalogProducts',
            'startDate',
            'endDate',
            'categoryId',
            'selectedCategoryIds',
            'search',
            'selectedProductIds'
        ));
    }

    /**
     * 13. Item vs Transaction Report (Drug-Wise Sales Invoices & GRN Procurement Report)
     * View how a selected drug/item has been sold in a given date period (with sold quantities,
     * unit selling prices, sold amounts, and instant Invoice preview/reprint) alongside how it was
     * received via GRN (supplier, batch, cost/retail price, and instant GRN voucher preview) on the same page.
     */
    public function itemVsTransaction(Request $request)
    {
        $products = Product::with('category:id,name')
            ->withSum('batches as live_stock_sum', 'stock_quantity')
            ->orderBy('brand_name')
            ->get();

        // Default to the most recently sold product if product_id parameter wasn't explicitly passed
        if ($request->has('product_id')) {
            $selectedProductId = $request->get('product_id');
        } else {
            $latestSoldItem = SaleItem::whereHas('sale', fn($q) => $q->where('status', 'completed'))
                ->latest()
                ->first();
            $selectedProductId = $latestSoldItem ? $latestSoldItem->product_id : $products->first()?->id;
        }

        $selectedProduct = $selectedProductId ? $products->firstWhere('id', (int) $selectedProductId) : null;
        $selectedProductId = $selectedProduct ? $selectedProduct->id : '';

        // Date range handling (supports empty for All Time, or start_date & end_date)
        $preset = $request->get('preset', '');
        if ($preset === 'today') {
            $startDate = now()->toDateString();
            $endDate = now()->toDateString();
        } elseif ($preset === 'yesterday') {
            $startDate = now()->subDay()->toDateString();
            $endDate = now()->subDay()->toDateString();
        } elseif ($preset === 'last_7_days') {
            $startDate = now()->subDays(6)->toDateString();
            $endDate = now()->toDateString();
        } elseif ($preset === 'this_month') {
            $startDate = now()->startOfMonth()->toDateString();
            $endDate = now()->toDateString();
        } elseif ($preset === 'all_time') {
            $startDate = '';
            $endDate = '';
        } else {
            $startDate = $request->has('start_date')
                ? (string) $request->get('start_date')
                : now()->startOfMonth()->toDateString();
            $endDate = $request->has('end_date')
                ? (string) $request->get('end_date')
                : now()->toDateString();
        }

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $grnScope = $request->get('grn_scope', 'auto'); // 'auto', 'period', 'all'

        // 1. Query Sold Line Items (POS Sales) - Fast SQL Aggregate + Paginated Eager Load
        $saleItemsBaseQuery = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed');

        if ($startDate !== '') {
            $saleItemsBaseQuery->where('sales.created_at', '>=', Carbon::parse($startDate)->startOfDay());
        }
        if ($endDate !== '') {
            $saleItemsBaseQuery->where('sales.created_at', '<=', Carbon::parse($endDate)->endOfDay());
        }
        if ($selectedProductId) {
            $saleItemsBaseQuery->where('sale_items.product_id', $selectedProductId);
        }

        $salesAgg = (clone $saleItemsBaseQuery)
            ->selectRaw('
                COUNT(*) as lines_count,
                COUNT(DISTINCT sale_items.sale_id) as invoices_count,
                COALESCE(SUM(sale_items.quantity), 0) as total_qty_sold,
                COALESCE(SUM(sale_items.subtotal), 0) as total_sold_amount,
                COALESCE(SUM(sale_items.quantity * sale_items.cost_price), 0) as total_cogs
            ')
            ->first();

        $salesSummary = [
            'total_qty_sold' => (int) ($salesAgg->total_qty_sold ?? 0),
            'total_sold_amount' => (float) ($salesAgg->total_sold_amount ?? 0),
            'total_cogs' => (float) ($salesAgg->total_cogs ?? 0),
            'invoices_count' => (int) ($salesAgg->invoices_count ?? 0),
            'lines_count' => (int) ($salesAgg->lines_count ?? 0),
        ];
        $salesSummary['gross_profit'] = $salesSummary['total_sold_amount'] - $salesSummary['total_cogs'];

        $sortBy = $request->get('sort_by', 'date');
        $sortDir = strtolower((string) $request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $saleItemsQuery = (clone $saleItemsBaseQuery)
            ->with([
                'sale.customer',
                'sale.cashier',
                'sale.items.product',
                'product',
                'batch',
            ]);

        if ($sortBy === 'amount') {
            $saleItemsQuery->orderBy('sale_items.subtotal', $sortDir);
        } elseif ($sortBy === 'qty') {
            $saleItemsQuery->orderBy('sale_items.quantity', $sortDir);
        } elseif ($sortBy === 'name') {
            $saleItemsQuery->leftJoin('customers', 'sales.customer_id', '=', 'customers.id')
                ->orderByRaw("COALESCE(customers.name, 'Walk-in Customer') {$sortDir}");
        } else {
            $saleItemsQuery->orderBy('sales.created_at', $sortDir);
        }

        $saleItems = $saleItemsQuery
            ->select('sale_items.*')
            ->paginate(20, ['*'], 'sales_page');

        // 2. Query GRN Consignment Line Items (How item was received) - Fast SQL Aggregate + Paginated Eager Load
        $baseGrnQuery = GrnItem::join('grns', 'grn_items.grn_id', '=', 'grns.id');

        if ($selectedProductId) {
            $baseGrnQuery->where('grn_items.product_id', $selectedProductId);
        }

        $periodGrnQuery = clone $baseGrnQuery;
        if ($startDate !== '') {
            $startDt = Carbon::parse($startDate)->startOfDay();
            $periodGrnQuery->where(function ($q) use ($startDate, $startDt) {
                $q->where('grns.invoice_date', '>=', $startDate)
                  ->orWhere('grn_items.created_at', '>=', $startDt);
            });
        }
        if ($endDate !== '') {
            $endDt = Carbon::parse($endDate)->endOfDay();
            $periodGrnQuery->where(function ($q) use ($endDate, $endDt) {
                $q->where('grns.invoice_date', '<=', $endDate)
                  ->orWhere('grn_items.created_at', '<=', $endDt);
            });
        }

        $periodGrnCount = (clone $periodGrnQuery)->count();
        $showingHistoricalGrnsFallback = false;

        if ($grnScope === 'all') {
            $activeGrnQuery = $baseGrnQuery;
        } elseif ($grnScope === 'period') {
            $activeGrnQuery = $periodGrnQuery;
        } else {
            if ($periodGrnCount > 0 || !$selectedProductId) {
                $activeGrnQuery = $periodGrnQuery;
            } else {
                $activeGrnQuery = $baseGrnQuery;
                $showingHistoricalGrnsFallback = ($startDate !== '' || $endDate !== '');
            }
        }

        $grnAgg = (clone $activeGrnQuery)
            ->selectRaw('
                COUNT(DISTINCT grn_items.grn_id) as grns_count,
                COALESCE(SUM(grn_items.quantity_received), 0) as total_qty_received,
                COALESCE(SUM(grn_items.free_bonus_qty), 0) as total_bonus_received,
                COALESCE(SUM(grn_items.subtotal), 0) as total_grn_amount
            ')
            ->first();

        $grnSummary = [
            'total_qty_received' => (int) ($grnAgg->total_qty_received ?? 0),
            'total_bonus_received' => (int) ($grnAgg->total_bonus_received ?? 0),
            'total_units_added' => (int) (($grnAgg->total_qty_received ?? 0) + ($grnAgg->total_bonus_received ?? 0)),
            'total_grn_amount' => (float) ($grnAgg->total_grn_amount ?? 0),
            'grns_count' => (int) ($grnAgg->grns_count ?? 0),
            'period_grn_count' => $periodGrnCount,
        ];

        $grnItemsQuery = (clone $activeGrnQuery)
            ->with([
                'grn.supplier',
                'grn.receiver',
                'grn.items.product',
                'product',
            ]);

        if ($sortBy === 'amount') {
            $grnItemsQuery->orderBy('grn_items.subtotal', $sortDir);
        } elseif ($sortBy === 'qty') {
            $grnItemsQuery->orderBy('grn_items.quantity_received', $sortDir);
        } elseif ($sortBy === 'name') {
            $grnItemsQuery->leftJoin('suppliers', 'grns.supplier_id', '=', 'suppliers.id')
                ->orderBy('suppliers.name', $sortDir);
        } else {
            $grnItemsQuery->orderBy('grns.invoice_date', $sortDir)
                ->orderBy('grn_items.id', $sortDir);
        }

        $grnItems = $grnItemsQuery
            ->select('grn_items.*')
            ->paginate(20, ['*'], 'grn_page');

        return view('reports.item_vs_transaction', compact(
            'products',
            'selectedProduct',
            'selectedProductId',
            'startDate',
            'endDate',
            'preset',
            'grnScope',
            'showingHistoricalGrnsFallback',
            'saleItems',
            'salesSummary',
            'grnItems',
            'grnSummary'
        ));
    }
}
