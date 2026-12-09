<?php

use App\Http\Controllers\POSController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\GeminiAIController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\WarrantyController;
use App\Http\Controllers\ReceiptHistoryController;
use App\Http\Controllers\CashierPortalController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\RepairController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ShiftReportController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ReceiptPrintController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Models\Sale;
use App\Models\DeviceImei;
use App\Models\Product;
use App\Models\Repair;
use Carbon\Carbon;

use Illuminate\Support\Facades\DB;

// Public Image Routes
Route::get('/images/store-logo', [SettingController::class, 'serveLogo'])->name('images.store_logo');
Route::get('/images/profile/{id}', [ProfileController::class, 'servePhoto'])->name('images.profile_photo');

// QZ Tray Digital Certificate & Signature Handshake
Route::get('/api/receipts/qz-certificate', [ReceiptPrintController::class, 'qzCertificate'])->name('receipts.qz-certificate');
Route::post('/api/receipts/qz-sign', [ReceiptPrintController::class, 'qzSign'])->name('receipts.qz-sign');

Route::get('/fix-sequences', function () {
    $results = \App\Services\DatabaseSequenceService::syncAll();
    return response()->json([
        'status' => 'success',
        'database_driver' => DB::getDriverName(),
        'results' => $results,
    ]);
});

Route::get('/', function (\Illuminate\Http\Request $request) {
    if (auth()->check()) {
        $role = auth()->user()->role;
        if ($role === 'cashier') {
            return redirect()->route('cashier.index');
        } elseif ($role === 'technician') {
            return redirect()->route('technician.index');
        }
        return redirect()->route('dashboard');
    }
    return redirect()->route('login');
});

Route::get('/dashboard', function () {
    $todayStart = Carbon::today()->startOfDay();
    $todayEnd = Carbon::today()->endOfDay();

    $todayDirectSales = Sale::whereBetween('sale_date', [$todayStart, $todayEnd])
        ->whereNull('repair_id')
        ->whereIn('payment_status', ['Paid', 'Refunded'])
        ->where('payment_method', '!=', 'Layaway')
        ->sum('final_amount');

    $todayLayawayPayments = \App\Models\LayawayPayment::whereBetween('payment_date', [$todayStart, $todayEnd])
        ->sum('amount_paid');

    $todayInvoicePayments = \App\Models\InvoicePayment::whereBetween('payment_date', [$todayStart, $todayEnd])
        ->sum('amount');

    $todayRefunds = \App\Models\Expense::whereBetween('expense_date', [$todayStart, $todayEnd])
        ->whereIn('category', ['Refund', 'Refund (Past Shift)'])
        ->sum('amount');

    $todaySales = $todayDirectSales + $todayLayawayPayments + $todayInvoicePayments - $todayRefunds;
    $inStockCount = DeviceImei::where('status', 'In Stock')->count();
    $bulkStockCount = (int) Product::where('type', 'bulk')->where('quantity', '>', 0)->sum('quantity');
    $scrappedCount = DeviceImei::where('status', 'Defective')->count();
    $lowStockCount = Cache::remember('global_low_stock_count', 90, function () {
        return Product::where(function ($query) {
            $query->where('type', 'bulk')->where('quantity', '>', 0)->where('quantity', '<', 5);
        })->orWhere(function ($query) {
            $query->where('type', 'serialized')
                  ->whereRaw("(SELECT COUNT(*) FROM device_imeis WHERE device_imeis.product_id = products.id AND device_imeis.status = 'In Stock') BETWEEN 1 AND 4");
        })->count();
    });

    $activeRepairsCount = Repair::whereIn('status', ['Pending', 'In Progress'])->count();
    $completedRepairsToday = Repair::whereIn('status', ['Completed', 'Delivered'])->whereBetween('updated_at', [$todayStart, $todayEnd])->count();

    // 4 grouped range queries instead of 28 per-day queries
    $salesData = Cache::remember('dashboard_sales_7days', 120, function () {
        $start = Carbon::today()->subDays(6)->startOfDay();
        $end = Carbon::today()->endOfDay();

        $directByDay = Sale::whereBetween('sale_date', [$start, $end])
            ->whereNull('repair_id')
            ->whereIn('payment_status', ['Paid', 'Refunded'])
            ->where('payment_method', '!=', 'Layaway')
            ->selectRaw('DATE(sale_date) as d, COALESCE(SUM(final_amount), 0) as total')
            ->groupByRaw('DATE(sale_date)')
            ->pluck('total', 'd');

        $layawayByDay = \App\Models\LayawayPayment::whereBetween('payment_date', [$start, $end])
            ->selectRaw('DATE(payment_date) as d, COALESCE(SUM(amount_paid), 0) as total')
            ->groupByRaw('DATE(payment_date)')
            ->pluck('total', 'd');

        $invoiceByDay = \App\Models\InvoicePayment::whereBetween('payment_date', [$start, $end])
            ->selectRaw('DATE(payment_date) as d, COALESCE(SUM(amount), 0) as total')
            ->groupByRaw('DATE(payment_date)')
            ->pluck('total', 'd');

        $refundsByDay = \App\Models\Expense::whereBetween('expense_date', [$start, $end])
            ->whereIn('category', ['Refund', 'Refund (Past Shift)'])
            ->selectRaw('DATE(expense_date) as d, COALESCE(SUM(amount), 0) as total')
            ->groupByRaw('DATE(expense_date)')
            ->pluck('total', 'd');

        return collect(range(6, 0))->map(function ($days) use ($directByDay, $layawayByDay, $invoiceByDay, $refundsByDay) {
            $date = Carbon::today()->subDays($days);
            $key = $date->toDateString();
            $total = (float) ($directByDay[$key] ?? 0)
                + (float) ($layawayByDay[$key] ?? 0)
                + (float) ($invoiceByDay[$key] ?? 0)
                - (float) ($refundsByDay[$key] ?? 0);

            return [
                'date' => $date->format('M d'),
                'sales' => $total,
            ];
        });
    });

    $recentSales = Sale::with('customer', 'user')->orderBy('created_at', 'desc')->take(5)->get()->map(function ($sale) {
        return [
            'id' => $sale->id,
            'customer_name' => $sale->customer ? $sale->customer->name : 'Walk-in',
            'amount' => $sale->final_amount,
            'time' => $sale->created_at->diffForHumans(),
            'cashier' => $sale->user ? $sale->user->name : 'System',
            'cashier_photo' => $sale->user ? $sale->user->profile_photo_url : 'https://ui-avatars.com/api/?name=System&color=7F9CF5&background=EBF4FF',
            'payment_status' => $sale->payment_status
        ];
    });

    $serializedInventoryCost = (float) DeviceImei::where('status', 'In Stock')->sum('cost_price');
    $bulkInventoryCost = (float) Product::where('type', 'bulk')->where('quantity', '>', 0)
        ->selectRaw('COALESCE(SUM(quantity * cost_price), 0) as total')
        ->value('total');
    $inventoryValue = $serializedInventoryCost + $bulkInventoryCost;

    $topBrands = Cache::remember('dashboard_top_brands', 180, function () {
        return \Illuminate\Support\Facades\DB::table('sale_items')
            ->leftJoin('device_imeis', 'sale_items.device_imei_id', '=', 'device_imeis.id')
            ->join('products', function ($join) {
                $join->on('products.id', '=', \Illuminate\Support\Facades\DB::raw('COALESCE(sale_items.product_id, device_imeis.product_id)'));
            })
            ->join('brands', 'products.brand_id', '=', 'brands.id')
            ->select('brands.name', \Illuminate\Support\Facades\DB::raw('SUM(sale_items.quantity) as value'))
            ->groupBy('brands.name')
            ->orderByDesc('value')
            ->limit(5)
            ->get();
    });

    $dealerPendingInwardCount = \App\Models\DealerItem::where('direction', 'inward')
        ->whereRaw('(quantity - quantity_sold - quantity_returned) > 0')
        ->count();
    $dealerOwedAmount = (float) \App\Models\DealerItem::where('direction', 'inward')
        ->where('quantity_sold', '>', 0)
        ->selectRaw("COALESCE(SUM(CASE WHEN (quantity_sold * COALESCE(NULLIF(wholesale_cost, 0), dealer_price, 0) - COALESCE(settlement_amount, 0)) > 0 THEN (quantity_sold * COALESCE(NULLIF(wholesale_cost, 0), dealer_price, 0) - COALESCE(settlement_amount, 0)) ELSE 0 END), 0) as total")
        ->value('total');
    $dealerOutwardPendingCount = \App\Models\DealerItem::where(function ($q) {
            $q->where('direction', 'outward')->orWhereNull('direction');
        })
        ->where('status', 'Pending')
        ->count();
    $dealerOutwardOverdueCount = \App\Models\DealerItem::where(function ($q) {
            $q->where('direction', 'outward')->orWhereNull('direction');
        })
        ->where('status', 'Pending')
        ->where('expected_return_date', '<', Carbon::today())
        ->count();

    // Fetch active partial layaways ONCE and reuse for KPIs + Follow-Ups queue
    $activeLayaways = Sale::with(['customer', 'layawayPayments', 'saleItems.product.brand'])
        ->where('payment_status', 'Partial')
        ->get();
    $activeLayawaysCount = $activeLayaways->count();
    $totalLayawayReceivable = (float) $activeLayaways->sum(function ($sale) {
        return max(0, $sale->final_amount - $sale->layawayPayments->sum('amount_paid'));
    });

    $todayRepairRevenue = (float) \App\Models\LayawayPayment::whereHas('sale', function ($q) {
            $q->whereNotNull('repair_id');
        })
        ->whereBetween('payment_date', [$todayStart, $todayEnd])
        ->sum('amount_paid');

    $activeDrawersCount = \App\Models\CashDrawer::where('status', 'open')->count();
    $todayExpenses = (float) \App\Models\Expense::whereBetween('expense_date', [$todayStart, $todayEnd])
        ->whereNotIn('category', ['Refund', 'Refund (Past Shift)'])
        ->sum('amount');

    // Unified Overdue & Follow-Ups Collection Queue (Layaways + B2B Invoices + Outward Dealer Consignments)
    $followUpItems = collect();

    foreach ($activeLayaways as $sale) {
        $paid = (float) $sale->layawayPayments->sum('amount_paid');
        $bal = max(0, (float) $sale->final_amount - $paid);
        if ($bal <= 0) continue;
        $daysOpen = $sale->sale_date ? (int) Carbon::parse($sale->sale_date)->diffInDays(Carbon::today()) : 0;
        $itemTitle = $sale->saleItems->map(fn($si) => trim(($si->product?->brand?->name ?? '') . ' ' . ($si->product?->model_name ?? '')))->filter()->implode(', ') ?: ('Receipt #' . $sale->id);
        $followUpItems->push([
            'id' => 'layaway-' . $sale->id,
            'type' => 'layaway',
            'type_label' => 'Layaway',
            'name' => $sale->customer?->name ?: 'Walk-in Customer',
            'phone' => $sale->customer?->phone ?: '',
            'reference' => $itemTitle,
            'amount' => $bal,
            'is_overdue' => $daysOpen >= 14,
            'due_label' => $daysOpen > 0 ? "{$daysOpen}d open" : 'Today',
            'href' => '/layaways',
        ]);
    }

    $invoiceFollowUps = \App\Models\Invoice::with('customer')
        ->whereIn('payment_status', ['Unpaid', 'Partial'])
        ->where('status', '!=', 'Cancelled')
        ->get();
    foreach ($invoiceFollowUps as $inv) {
        $bal = max(0, (float) $inv->total_amount - (float) ($inv->paid_amount ?? 0));
        if ($bal <= 0) continue;
        $dueDate = $inv->due_date ? Carbon::parse($inv->due_date) : null;
        $isOverdue = $dueDate ? $dueDate->lt(Carbon::today()) : false;
        $followUpItems->push([
            'id' => 'invoice-' . $inv->id,
            'type' => 'invoice',
            'type_label' => 'B2B Invoice',
            'name' => $inv->customer?->name ?: ($inv->client_name ?? 'Corporate Client'),
            'phone' => $inv->customer?->phone ?: '',
            'reference' => $inv->invoice_number ?: ('Invoice #' . $inv->id),
            'amount' => $bal,
            'is_overdue' => $isOverdue,
            'due_label' => $dueDate ? ($isOverdue ? 'Overdue since ' . $dueDate->format('d M') : 'Due ' . $dueDate->format('d M')) : 'Unpaid',
            'href' => '/invoices/' . $inv->id,
        ]);
    }

    $dealerFollowUps = \App\Models\DealerItem::with(['dealer', 'deviceImei.product.brand'])
        ->where(fn($q) => $q->where('direction', 'outward')->orWhereNull('direction'))
        ->where('status', 'Pending')
        ->get();
    foreach ($dealerFollowUps as $di) {
        $dueDate = $di->expected_return_date ? Carbon::parse($di->expected_return_date) : null;
        $isOverdue = $dueDate ? $dueDate->lt(Carbon::today()) : false;
        $phoneTitle = trim(($di->deviceImei?->product?->brand?->name ?? '') . ' ' . ($di->deviceImei?->product?->model_name ?? ($di->device_name ?? 'Consigned Device')));
        $followUpItems->push([
            'id' => 'dealer-' . $di->id,
            'type' => 'dealer',
            'type_label' => 'Dealer Outward',
            'name' => $di->dealer?->name ?: 'Partner Dealer',
            'phone' => $di->dealer?->phone ?: '',
            'reference' => $phoneTitle . ($di->deviceImei?->imei ? ' (IMEI: ' . $di->deviceImei->imei . ')' : ''),
            'amount' => (float) ($di->dealer_price ?: $di->deviceImei?->selling_price ?: 0),
            'is_overdue' => $isOverdue,
            'due_label' => $dueDate ? ($isOverdue ? 'Overdue since ' . $dueDate->format('d M') : 'Expected ' . $dueDate->format('d M')) : 'Out with dealer',
            'href' => '/dealers/' . $di->dealer_id,
        ]);
    }

    $followUpItems = $followUpItems
        ->sortByDesc(fn($item) => ($item['is_overdue'] ? 100000000000 : 0) + $item['amount'])
        ->take(12)
        ->values();

    return Inertia::render('Dashboard', [
        'todaySales' => $todaySales,
        'inStockCount' => $inStockCount,
        'bulkStockCount' => $bulkStockCount,
        'scrappedCount' => $scrappedCount,
        'lowStockCount' => $lowStockCount,
        'activeRepairsCount' => $activeRepairsCount,
        'completedRepairsToday' => $completedRepairsToday,
        'salesData' => $salesData,
        'recentSales' => $recentSales,
        'inventoryValue' => $inventoryValue,
        'topBrands' => $topBrands,
        'dealerMetrics' => [
            'pendingInwardCount' => $dealerPendingInwardCount,
            'owedAmount' => $dealerOwedAmount,
            'outwardPendingCount' => $dealerOutwardPendingCount,
            'outwardOverdueCount' => $dealerOutwardOverdueCount,
        ],
        'layawayMetrics' => [
            'activeCount' => $activeLayawaysCount,
            'totalReceivable' => $totalLayawayReceivable,
            'todayCollections' => (float) $todayLayawayPayments,
        ],
        'repairMetrics' => [
            'activeCount' => $activeRepairsCount,
            'completedToday' => $completedRepairsToday,
            'todayRevenue' => $todayRepairRevenue,
        ],
        'shiftMetrics' => [
            'activeDrawersCount' => $activeDrawersCount,
            'todayExpenses' => $todayExpenses,
        ],
        'followUpItems' => $followUpItems,
        'shopName' => \App\Models\Setting::get('shop_name', 'SmartPOS'),
    ]);
})->middleware(['auth', 'verified', 'role:admin,manager'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::middleware('role:admin,manager,cashier')->group(function () {
        Route::get('/cashier', [CashierPortalController::class, 'index'])->name('cashier.index');
        Route::get('/pos', [POSController::class, 'index'])->name('pos.index');
        Route::get('/pos/receipt/{sale}', [POSController::class, 'receipt'])->name('pos.receipt');
        Route::get('/receipts', [ReceiptHistoryController::class, 'index'])->name('receipts.index');
        Route::post('/api/receipts/{sale}/refund', [ReceiptHistoryController::class, 'refund']);
        Route::post('/api/receipts/{sale}/exchange', [ReceiptHistoryController::class, 'exchange'])->name('receipts.exchange');
        Route::post('/api/receipts/{sale}/print', [ReceiptPrintController::class, 'print'])->name('receipts.print');
        Route::post('/api/receipts/test-print', [ReceiptPrintController::class, 'testPrint'])->name('receipts.test-print');
        Route::get('/api/receipts/{sale}/pdf', [ReceiptPrintController::class, 'pdf'])->name('receipts.pdf');
        Route::get('/api/settings/printer', [ReceiptPrintController::class, 'getSettings'])->name('settings.printer.get');
        Route::post('/api/settings/printer', [ReceiptPrintController::class, 'saveSettings'])->name('settings.printer.save');
        Route::post('/api/pos/validate-imei', [POSController::class, 'validateImei']);
        Route::post('/api/pos/checkout', [POSController::class, 'checkout']);
        Route::get('/api/pos/inventory-search', [POSController::class, 'inventorySearch']);

        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::post('/api/customers', [CustomerController::class, 'store']);
        Route::put('/api/customers/{customer}', [CustomerController::class, 'update']);
        Route::delete('/api/customers/{customer}', [CustomerController::class, 'destroy']);
        Route::get('/api/customers/{customer}/history', [CustomerController::class, 'history']);

        Route::get('/warranties', [WarrantyController::class, 'index'])->name('warranties.index');
        Route::post('/api/warranties/lookup', [WarrantyController::class, 'lookup']);
        Route::post('/api/warranties', [WarrantyController::class, 'store']);
        Route::put('/api/warranties/{claim}', [WarrantyController::class, 'update']);

        Route::get('/cash-drawer', [\App\Http\Controllers\CashDrawerController::class, 'index'])->name('cash-drawer.index');
        Route::post('/cash-drawer/open', [\App\Http\Controllers\CashDrawerController::class, 'open']);
        Route::post('/cash-drawer/close', [\App\Http\Controllers\CashDrawerController::class, 'close']);
        Route::get('/cash-drawer/history', [\App\Http\Controllers\CashDrawerController::class, 'history'])->name('cash-drawer.history');
        Route::get('/cash-drawer/{drawer}/report', [ShiftReportController::class, 'generate'])->name('cash-drawer.report');
        
        Route::get('/expenses', [\App\Http\Controllers\ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [\App\Http\Controllers\ExpenseController::class, 'store']);
        Route::put('/api/expenses/{expense}', [\App\Http\Controllers\ExpenseController::class, 'update']);
        Route::delete('/api/expenses/{expense}', [\App\Http\Controllers\ExpenseController::class, 'destroy']);
        Route::get('/api/expenses/export', [\App\Http\Controllers\ExpenseController::class, 'export'])->middleware('role:admin,manager');
        
        Route::get('/layaways', [\App\Http\Controllers\LayawayController::class, 'index'])->name('layaways.index');
        Route::post('/layaways/{sale}/payments', [\App\Http\Controllers\LayawayController::class, 'storePayment'])->name('layaways.payments.store');
        Route::post('/layaways/{sale}/collection', [\App\Http\Controllers\LayawayController::class, 'toggleCollection'])->name('layaways.collection.toggle');

        // B2B Quotations
        Route::get('/quotations', [\App\Http\Controllers\QuotationController::class, 'index'])->name('quotations.index');
        Route::get('/quotations/create', [\App\Http\Controllers\QuotationController::class, 'create'])->name('quotations.create');
        Route::post('/quotations', [\App\Http\Controllers\QuotationController::class, 'store'])->name('quotations.store');
        Route::get('/quotations/{quotation}', [\App\Http\Controllers\QuotationController::class, 'show'])->name('quotations.show');
        Route::get('/quotations/{quotation}/edit', [\App\Http\Controllers\QuotationController::class, 'edit'])->name('quotations.edit');
        Route::put('/quotations/{quotation}', [\App\Http\Controllers\QuotationController::class, 'update'])->name('quotations.update');
        Route::delete('/quotations/{quotation}', [\App\Http\Controllers\QuotationController::class, 'destroy'])->name('quotations.destroy');
        Route::post('/quotations/{quotation}/convert', [\App\Http\Controllers\QuotationController::class, 'convertToInvoice'])->name('quotations.convert');
        Route::get('/quotations/{quotation}/pdf', [\App\Http\Controllers\QuotationController::class, 'printPdf'])->name('quotations.pdf');

        // B2B Invoices & Credit Sales
        Route::get('/invoices', [\App\Http\Controllers\InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/invoices/create', [\App\Http\Controllers\InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('/invoices', [\App\Http\Controllers\InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('/invoices/{invoice}', [\App\Http\Controllers\InvoiceController::class, 'show'])->name('invoices.show');
        Route::post('/invoices/{invoice}/payments', [\App\Http\Controllers\InvoiceController::class, 'recordPayment'])->name('invoices.payments.store');
        Route::get('/invoices/{invoice}/pdf', [\App\Http\Controllers\InvoiceController::class, 'printPdf'])->name('invoices.pdf');
        Route::get('/invoices/payments/{payment}/receipt-pdf', [\App\Http\Controllers\InvoiceController::class, 'printReceiptPdf'])->name('invoices.payments.receipt-pdf');
        Route::post('/invoices/{invoice}/cancel', [\App\Http\Controllers\InvoiceController::class, 'cancel'])->name('invoices.cancel');
        Route::delete('/invoices/{invoice}', [\App\Http\Controllers\InvoiceController::class, 'destroy'])->name('invoices.destroy');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/two-factor/toggle', [\App\Http\Controllers\TwoFactorController::class, 'toggle'])->name('two-factor.toggle');

    // SmartPOS AI Chatbot Assistant API Route
    Route::post('/api/gemini/ask', [\App\Http\Controllers\GeminiAIController::class, 'ask'])->name('gemini.ask');

    // Repairs
    Route::prefix('repairs')->name('repairs.')->group(function () {
        Route::get('/', [RepairController::class, 'index'])->name('index');
        Route::post('/', [RepairController::class, 'store'])->name('store');
        Route::put('/{repair}', [RepairController::class, 'update'])->name('update');
        Route::delete('/{repair}', [RepairController::class, 'destroy'])->name('destroy');
        Route::get('/{repair}/print', [RepairController::class, 'printTicket'])->name('print');
        Route::get('/{repair}/receipt', [RepairController::class, 'printReceipt'])->name('receipt');
        Route::post('/{repair}/payments', [RepairController::class, 'storePayment'])->name('payments.store');
        
        // Parts
        Route::post('/{repair}/parts', [\App\Http\Controllers\RepairPartController::class, 'store'])->name('parts.store');
        Route::delete('/{repair}/parts/{part}', [\App\Http\Controllers\RepairPartController::class, 'destroy'])->name('parts.destroy');
    });

    // Repair Excel Export (Accessible to all authenticated staff with repair access)
    Route::get('/api/export/repairs', [\App\Http\Controllers\ExportController::class, 'exportRepairs'])->name('export.repairs');

    // Technician Portal
    Route::middleware('role:technician,admin,manager')->group(function () {
        Route::get('/technician', [\App\Http\Controllers\TechnicianPortalController::class, 'index'])->name('technician.index');
    });

    // Dealers / Partner Items
    Route::get('/dealers/dashboard', [\App\Http\Controllers\DealerController::class, 'dashboard'])->name('dealers.dashboard');
    Route::get('/dealers', [\App\Http\Controllers\DealerController::class, 'index'])->name('dealers.index');
    Route::post('/api/dealers', [\App\Http\Controllers\DealerController::class, 'store'])->name('dealers.store');
    Route::get('/dealers/issue', [\App\Http\Controllers\DealerController::class, 'issue'])->name('dealers.issue');
    Route::get('/api/dealers/search-device', [\App\Http\Controllers\DealerController::class, 'searchDevice'])->name('dealers.search-device');
    Route::post('/api/dealers/issue', [\App\Http\Controllers\DealerController::class, 'storeIssue'])->name('dealers.store-issue');
    Route::post('/api/dealers/inward', [\App\Http\Controllers\DealerController::class, 'storeInward'])->name('dealers.store-inward');
    Route::get('/dealers/{dealer}', [\App\Http\Controllers\DealerController::class, 'show'])->name('dealers.show');
    Route::get('/dealers/{dealer}/statement', [\App\Http\Controllers\DealerController::class, 'generateStatement'])->name('dealers.statement');
    Route::put('/api/dealers/{dealer}', [\App\Http\Controllers\DealerController::class, 'update'])->name('dealers.update');
    Route::delete('/api/dealers/{dealer}', [\App\Http\Controllers\DealerController::class, 'destroy'])->name('dealers.destroy');
    Route::post('/api/dealers/items/{item}/sold', [\App\Http\Controllers\DealerController::class, 'markSold'])->name('dealers.mark-sold');
    Route::post('/api/dealers/items/{item}/returned', [\App\Http\Controllers\DealerController::class, 'markReturned'])->name('dealers.mark-returned');
    Route::post('/api/dealers/items/{item}/settle', [\App\Http\Controllers\DealerController::class, 'settleInward'])->name('dealers.settle');
    Route::get('/dealers/items/{item}/voucher', [\App\Http\Controllers\DealerController::class, 'generatePayoutVoucher'])->name('dealers.voucher');
    Route::put('/api/dealers/items/{item}', [\App\Http\Controllers\DealerController::class, 'updateItem'])->name('dealers.update-item');
    Route::delete('/api/dealers/items/{item}', [\App\Http\Controllers\DealerController::class, 'destroyItem'])->name('dealers.destroy-item');

    // Stock Audits
    Route::get('/inventory/audits', [\App\Http\Controllers\StockAuditController::class, 'index'])->name('inventory.audits.index');
    Route::post('/inventory/audits', [\App\Http\Controllers\StockAuditController::class, 'store'])->name('inventory.audits.store');
    Route::get('/inventory/audits/{audit}', [\App\Http\Controllers\StockAuditController::class, 'show'])->name('inventory.audits.show');
    Route::post('/api/inventory/audits/{audit}/scan', [\App\Http\Controllers\StockAuditController::class, 'scan'])->name('inventory.audits.scan');
    Route::post('/api/inventory/audits/{audit}/complete', [\App\Http\Controllers\StockAuditController::class, 'complete'])->name('inventory.audits.complete');
    Route::get('/inventory/audits/{audit}/export', [\App\Http\Controllers\StockAuditController::class, 'export'])->name('inventory.audits.export');
    Route::delete('/inventory/audits/{audit}', [\App\Http\Controllers\StockAuditController::class, 'destroy'])->name('inventory.audits.destroy');

    // Customer Statement
    Route::get('/customers/{customer}/statement', [\App\Http\Controllers\CustomerController::class, 'generateStatement'])->name('customers.statement');

    Route::middleware(['role:admin,manager'])->group(function () {
        // Suppliers
        Route::get('/suppliers', [\App\Http\Controllers\SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/api/suppliers', [\App\Http\Controllers\SupplierController::class, 'store']);
        Route::get('/suppliers/{supplier}', [\App\Http\Controllers\SupplierController::class, 'show'])->name('suppliers.show');
        Route::get('/suppliers/{supplier}/statement', [\App\Http\Controllers\SupplierController::class, 'generateStatement'])->name('suppliers.statement');
        Route::put('/api/suppliers/{supplier}', [\App\Http\Controllers\SupplierController::class, 'update']);
        Route::post('/api/suppliers/{supplier}/refund-credit', [\App\Http\Controllers\SupplierController::class, 'refundCredit'])->name('suppliers.refund-credit');
        Route::delete('/api/suppliers/{supplier}', [\App\Http\Controllers\SupplierController::class, 'destroy']);

        // Purchases
        Route::get('/purchases/create', [\App\Http\Controllers\PurchaseController::class, 'create'])->name('purchases.create');
        Route::post('/api/purchases', [\App\Http\Controllers\PurchaseController::class, 'store']);
        Route::post('/api/purchases/{purchase}/receive', [\App\Http\Controllers\PurchaseController::class, 'receive']);
        Route::post('/api/purchases/{purchase}/cancel', [\App\Http\Controllers\PurchaseController::class, 'cancel'])->name('purchases.cancel');
        Route::post('/api/purchases/{purchase}/payments', [\App\Http\Controllers\PurchaseController::class, 'recordPayment'])->name('purchases.payments.store');
        Route::delete('/api/purchases/{purchase}', [\App\Http\Controllers\PurchaseController::class, 'destroy']);

        // Inventory
        Route::get('/inventory', [ProductController::class, 'index'])->name('inventory.index');
        Route::get('/inventory/labels', [ProductController::class, 'labelStudio'])->name('inventory.labels.studio');
        Route::get('/inventory/labels/print', [ProductController::class, 'printLabel'])->name('inventory.labels.print');
        Route::post('/api/products', [ProductController::class, 'store']);
        Route::post('/api/products/{product}', [ProductController::class, 'update']);
        Route::delete('/api/products/{product}', [ProductController::class, 'destroy']);
        Route::post('/api/products/imeis', [ProductController::class, 'addImeis']);
        Route::put('/api/products/imeis/{imei}', [ProductController::class, 'updateImei']);
        Route::delete('/api/products/imeis/{imei}', [ProductController::class, 'deleteImei']);
        
        // Inventory API endpoints matching frontend
        Route::post('/api/inventory/products', [ProductController::class, 'store']);
        Route::put('/api/inventory/products/{product}', [ProductController::class, 'update']);
        Route::delete('/api/inventory/products/{product}', [ProductController::class, 'destroy']);
        Route::post('/api/inventory/categories', [CategoryController::class, 'store']);
        Route::delete('/api/inventory/categories/{category}', [CategoryController::class, 'destroy']);
        Route::post('/api/inventory/brands', [BrandController::class, 'store']);
        Route::delete('/api/inventory/brands/{brand}', [BrandController::class, 'destroy']);
        Route::post('/api/inventory/stock', [ProductController::class, 'addStock']);
        Route::get('/api/inventory/{product}/stock', [ProductController::class, 'viewStock']);
        Route::put('/api/inventory/stock/{deviceImei}', [ProductController::class, 'updateStock']);
        Route::post('/api/inventory/stock/{deviceImei}/refurbish', [ProductController::class, 'addRefurbishmentCost'])->name('inventory.stock.refurbish');
        Route::post('/api/inventory/stock/{deviceImei}/return-supplier', [ProductController::class, 'returnToSupplier'])->name('inventory.stock.return-supplier');
        Route::post('/api/inventory/stock/{deviceImei}/receive-from-supplier', [ProductController::class, 'receiveFromSupplier'])->name('inventory.stock.receive-from-supplier');
        Route::post('/api/inventory/products/{product}/return-bulk-supplier', [ProductController::class, 'returnBulkToSupplier'])->name('inventory.products.return-bulk-supplier');
        Route::delete('/api/inventory/stock/{deviceImei}', [ProductController::class, 'destroyStock']);

        // Brands and Categories
        Route::get('/api/brands', [BrandController::class, 'index']);
        Route::post('/api/brands', [BrandController::class, 'store']);
        Route::put('/api/brands/{brand}', [BrandController::class, 'update']);
        Route::delete('/api/brands/{brand}', [BrandController::class, 'destroy']);
        Route::get('/api/categories', [CategoryController::class, 'index']);
        Route::post('/api/categories', [CategoryController::class, 'store']);
        Route::put('/api/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/api/categories/{category}', [CategoryController::class, 'destroy']);

    // Admin & Manager Only Routes
    Route::middleware(['role:admin,manager'])->group(function () {
        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::post('/api/reports/commissions/pay', [ReportController::class, 'payCommission'])->name('reports.commissions.pay');
        Route::get('/reports/profit-loss', [ReportController::class, 'profitLoss'])->name('reports.profit-loss');
        Route::get('/reports/profit-loss/export', [ReportController::class, 'exportProfitLoss'])->name('reports.profit-loss.export');
        Route::get('/reports/daily-z-report', [ReportController::class, 'dailyZReportPage'])->name('reports.daily-z-report.page');
        Route::get('/api/reports/daily-z-report', [ReportController::class, 'dailyZReport'])->name('reports.daily-z-report');
        Route::get('/api/global-search', [\App\Http\Controllers\GlobalSearchController::class, 'search'])->name('api.global-search');
        Route::get('/api/export/inventory', [\App\Http\Controllers\ExportController::class, 'exportInventory'])->name('export.inventory');
        Route::get('/api/export/sales', [\App\Http\Controllers\ExportController::class, 'exportSales'])->name('export.sales');

        // Accounts & Treasury Management
        Route::get('/accounts', [\App\Http\Controllers\AccountController::class, 'index'])->name('accounts.index');
        Route::post('/accounts', [\App\Http\Controllers\AccountController::class, 'store'])->name('accounts.store');
        Route::post('/accounts/sync', [\App\Http\Controllers\AccountController::class, 'syncHistorical'])->name('accounts.sync');
        Route::post('/accounts/transfer', [\App\Http\Controllers\AccountController::class, 'transfer'])->name('accounts.transfer');

        // Partner & Family Capital Management (must be defined BEFORE /accounts/{account} wildcard)
        Route::get('/accounts/partners', [\App\Http\Controllers\PartnerInvestorController::class, 'index'])->name('partners.index');
        Route::post('/accounts/partners', [\App\Http\Controllers\PartnerInvestorController::class, 'store'])->name('partners.store');
        Route::put('/accounts/partners/{partner}', [\App\Http\Controllers\PartnerInvestorController::class, 'update'])->name('partners.update');
        Route::delete('/accounts/partners/{partner}', [\App\Http\Controllers\PartnerInvestorController::class, 'destroy'])->name('partners.destroy');
        Route::post('/accounts/partners/{partner}/capital', [\App\Http\Controllers\PartnerInvestorController::class, 'addCapital'])->name('partners.add-capital');
        Route::post('/accounts/partners/{partner}/payout', [\App\Http\Controllers\PartnerInvestorController::class, 'payout'])->name('partners.payout');
        Route::post('/accounts/partners/{partner}/assign-stock', [\App\Http\Controllers\PartnerInvestorController::class, 'assignStock'])->name('partners.assign-stock');
        Route::delete('/accounts/partners/unassign-stock/{deviceImei}', [\App\Http\Controllers\PartnerInvestorController::class, 'unassignStock'])->name('partners.unassign-stock');
        Route::get('/accounts/partners/{partner}/pdf', [\App\Http\Controllers\PartnerInvestorController::class, 'printPdf'])->name('partners.pdf');

        // Account wildcard routes
        Route::get('/accounts/{account}', [\App\Http\Controllers\AccountController::class, 'show'])->whereNumber('account')->name('accounts.show');
        Route::put('/accounts/{account}', [\App\Http\Controllers\AccountController::class, 'update'])->whereNumber('account')->name('accounts.update');
        Route::post('/accounts/{account}/transaction', [\App\Http\Controllers\AccountController::class, 'recordTransaction'])->whereNumber('account')->name('accounts.transaction');
        Route::post('/accounts/{account}/reconcile', [\App\Http\Controllers\AccountController::class, 'reconcile'])->whereNumber('account')->name('accounts.reconcile');
        Route::delete('/accounts/{account}', [\App\Http\Controllers\AccountController::class, 'destroy'])->whereNumber('account')->name('accounts.destroy');
        Route::get('/accounts/{account}/statement', [\App\Http\Controllers\AccountController::class, 'statement'])->whereNumber('account')->name('accounts.statement');

        // Store & Thermal Printing Settings
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/api/settings', [SettingController::class, 'store']);
        Route::get('/settings/backup/download', [SettingController::class, 'downloadBackup'])->name('settings.backup.download');
    });

    // Admin Only Routes (Staff Management)
    Route::middleware(['role:admin'])->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/api/users', [UserController::class, 'store']);
        Route::put('/api/users/{user}', [UserController::class, 'update']);
        Route::delete('/api/users/{user}', [UserController::class, 'destroy']);
        Route::post('/api/users/{user}/suspend', [UserController::class, 'suspend']);
        Route::post('/api/users/{user}/reactivate', [UserController::class, 'reactivate']);
        Route::post('/api/users/{user}/reset-password', [UserController::class, 'resetPassword']);
    });

        // Sales History
        Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');

    });
});

require __DIR__.'/auth.php';
