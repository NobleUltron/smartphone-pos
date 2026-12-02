<?php

namespace App\Http\Controllers;

use App\Models\Dealer;
use App\Models\DealerItem;
use App\Models\DeviceImei;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\CashDrawer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;

class DealerController extends Controller
{
    public function dashboard()
    {
        $outwardQuery = DealerItem::where(function ($q) {
            $q->where('direction', 'outward')->orWhereNull('direction');
        });

        $inwardQuery = DealerItem::where('direction', 'inward');

        $inwardItemsAll = $inwardQuery->clone()->get();

        $weOweDealers = (float) $inwardItemsAll->where('quantity_sold', '>', 0)->sum(function ($item) {
            $unitCost = floatval($item->wholesale_cost ?? $item->dealer_price ?? 0);
            $totalOwed = $unitCost * $item->quantity_sold;
            $alreadyPaid = floatval($item->settlement_amount ?? 0);
            return max(0, $totalOwed - $alreadyPaid);
        });

        $inwardStockUnits = (int) $inwardItemsAll->sum(function ($item) {
            return max(0, $item->quantity - $item->quantity_sold - $item->quantity_returned);
        });

        $inwardSoldUnits = (int) $inwardItemsAll->sum('quantity_sold');
        $inwardTotalUnits = (int) $inwardItemsAll->sum('quantity');

        $unsettledInwardCount = $inwardItemsAll->filter(function ($item) {
            if ($item->quantity_sold <= 0) return false;
            $unitCost = floatval($item->wholesale_cost ?? $item->dealer_price ?? 0);
            $totalOwed = $unitCost * $item->quantity_sold;
            $alreadyPaid = floatval($item->settlement_amount ?? 0);
            return ($totalOwed - $alreadyPaid) > 0;
        })->count();

        $metrics = [
            // Outward (Given to Dealers)
            'items_out' => $outwardQuery->clone()->where('status', 'Pending')->count(),
            'pending_value' => (float) $outwardQuery->clone()->where('status', 'Pending')
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'serialized' THEN dealer_price ELSE dealer_price * (CASE WHEN quantity - quantity_sold - quantity_returned > 1 THEN quantity - quantity_sold - quantity_returned ELSE 1 END) END), 0) as total")
                ->value('total'),
            'sold_value' => (float) $outwardQuery->clone()->where('status', 'Sold')
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'serialized' THEN dealer_price ELSE dealer_price * (CASE WHEN quantity_sold > 1 THEN quantity_sold ELSE 1 END) END), 0) as total")
                ->value('total'),
            'items_sold' => $outwardQuery->clone()->where('status', 'Sold')->count(),
            'returned_value' => (float) $outwardQuery->clone()->where('status', 'Returned')
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'serialized' THEN dealer_price ELSE dealer_price * (CASE WHEN quantity_returned > 1 THEN quantity_returned ELSE 1 END) END), 0) as total")
                ->value('total'),
            'items_returned' => $outwardQuery->clone()->where('status', 'Returned')->count(),
            'overdue_items' => $outwardQuery->clone()->where('status', 'Pending')
                                         ->whereNotNull('expected_return_date')
                                         ->where('expected_return_date', '<', Carbon::today())
                                         ->count(),
            // Inward (Taken from Dealers)
            'we_owe_dealers' => $weOweDealers,
            'inward_stock_units' => $inwardStockUnits,
            'inward_sold_units' => $inwardSoldUnits,
            'inward_total_units' => $inwardTotalUnits,
            'unsettled_inward_count' => $unsettledInwardCount,
        ];

        $pendingItems = DealerItem::with(['dealer', 'deviceImei.product.brand', 'product.brand'])
            ->where(function ($q) {
                $q->where('direction', 'outward')->orWhereNull('direction');
            })
            ->where('status', 'Pending')
            ->orderBy('issued_at', 'desc')
            ->get();

        $inwardItems = DealerItem::with(['dealer', 'deviceImei.product.brand', 'product.brand', 'user', 'sale'])
            ->where('direction', 'inward')
            ->orderBy('issued_at', 'desc')
            ->get();
            
        $recentSold = DealerItem::with(['dealer', 'deviceImei.product.brand', 'product.brand'])
            ->where('status', 'Sold')
            ->orderBy('sold_at', 'desc')
            ->take(5)
            ->get();
            
        $recentReturned = DealerItem::with(['dealer', 'deviceImei.product.brand', 'product.brand'])
            ->where('status', 'Returned')
            ->orderBy('returned_at', 'desc')
            ->take(5)
            ->get();

        // Top Dealers Leaderboard by Outward Sales Value
        $topDealers = Dealer::withSum(['dealerItems as sales_value' => function ($q) {
            $q->where(function ($d) {
                $d->where('direction', 'outward')->orWhereNull('direction');
            })->where('status', 'Sold');
        }], DB::raw("CASE WHEN type = 'serialized' THEN dealer_price ELSE dealer_price * (CASE WHEN quantity_sold > 1 THEN quantity_sold ELSE 1 END) END"))
        ->withCount(['dealerItems as items_out_count' => function ($q) {
            $q->where(function ($d) {
                $d->where('direction', 'outward')->orWhereNull('direction');
            })->where('status', 'Pending');
        }])
        ->orderByDesc('sales_value')
        ->take(5)
        ->get();

        // 6-Month Network Sales & Issued Trend (Outward Consignments)
        $networkTrends = collect(range(5, 0))->map(function ($months) {
            $date = Carbon::today()->subMonths($months);
            $startOfMonth = $date->copy()->startOfMonth();
            $endOfMonth = $date->copy()->endOfMonth();

            $issuedValue = DealerItem::whereBetween('issued_at', [$startOfMonth, $endOfMonth])
                ->where(function ($q) {
                    $q->where('direction', 'outward')->orWhereNull('direction');
                })
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'serialized' THEN dealer_price ELSE dealer_price * (CASE WHEN quantity > 1 THEN quantity ELSE 1 END) END), 0) as total")
                ->value('total');

            $soldValue = DealerItem::where('status', 'Sold')
                ->where(function ($q) {
                    $q->where('direction', 'outward')->orWhereNull('direction');
                })
                ->where(function ($q) use ($startOfMonth, $endOfMonth) {
                    $q->whereBetween('sold_at', [$startOfMonth, $endOfMonth])
                      ->orWhere(function ($q2) use ($startOfMonth, $endOfMonth) {
                          $q2->whereNull('sold_at')
                             ->whereBetween('updated_at', [$startOfMonth, $endOfMonth]);
                      });
                })
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'serialized' THEN dealer_price ELSE dealer_price * (CASE WHEN quantity_sold > 1 THEN quantity_sold ELSE 1 END) END), 0) as total")
                ->value('total');

            return [
                'month' => $date->format('M Y'),
                'issued_value' => (float) $issuedValue,
                'sold_value' => (float) $soldValue,
            ];
        });

        $dealers = Dealer::orderBy('name')->get();
        $categories = \App\Models\Category::all();
        $brands = \App\Models\Brand::all();
        $products = \App\Models\Product::with(['brand', 'category'])->orderBy('model_name')->get();

        $userActiveDrawer = CashDrawer::where('user_id', auth()->id())
            ->where('status', 'open')
            ->first();
        $activeDrawerCash = $userActiveDrawer ? floatval($userActiveDrawer->calculateExpectedCash()) : 0;
        $paymentAccounts = \App\Models\PaymentAccount::where('is_active', true)->where('is_personal', false)->get(['id', 'name', 'type', 'provider', 'current_balance']);

        return Inertia::render('Dealers/Dashboard', [
            'metrics' => $metrics,
            'pendingItems' => $pendingItems,
            'inwardItems' => $inwardItems,
            'recentSold' => $recentSold,
            'recentReturned' => $recentReturned,
            'topDealers' => $topDealers,
            'networkTrends' => $networkTrends,
            'dealers' => $dealers,
            'categories' => $categories,
            'brands' => $brands,
            'products' => $products,
            'hasActiveDrawer' => !is_null($userActiveDrawer),
            'activeDrawerCash' => $activeDrawerCash,
            'paymentAccounts' => $paymentAccounts,
        ]);
    }

    public function index()
    {
        $dealers = Dealer::withCount(['dealerItems as pending_items_count' => function ($query) {
            $query->where('status', 'Pending');
        }])->withSum(['dealerItems as pending_value' => function ($query) {
            $query->where('status', 'Pending');
        }], 'dealer_price')->get();

        return Inertia::render('Dealers/Index', [
            'dealers' => $dealers
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email',
            'address' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        Dealer::create($validated);

        return redirect()->back()->with('success', 'Dealer added successfully.');
    }

    public function update(Request $request, Dealer $dealer)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email',
            'address' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $dealer->update($validated);

        return redirect()->back()->with('success', 'Dealer updated successfully.');
    }

    public function destroy(Dealer $dealer)
    {
        if ($dealer->dealerItems()->count() > 0) {
            return redirect()->back()->with('error', 'Cannot delete a dealer who has items history. Please use the edit feature instead.');
        }

        $dealer->delete();

        return redirect()->back()->with('success', 'Dealer deleted successfully.');
    }

    public function show(Dealer $dealer)
    {
        $dealer->load([
            'dealerItems' => function ($q) {
                $q->orderByDesc('id');
            },
            'dealerItems.deviceImei.product.brand',
            'dealerItems.product.brand',
            'dealerItems.user',
            'dealerItems.sale'
        ]);
        
        $outwardItems = $dealer->dealerItems()->where('direction', 'outward');
        $inwardItems = $dealer->dealerItems()->where('direction', 'inward');

        $dealerOwesUs = (float)$outwardItems->clone()->where('status', 'Pending')->sum(DB::raw('dealer_price * (quantity - quantity_sold - quantity_returned)'));
        
        $weOweDealer = (float)$inwardItems->clone()
            ->where('quantity_sold', '>', 0)
            ->get()
            ->sum(function ($item) {
                $unitCost = floatval($item->wholesale_cost ?? $item->dealer_price ?? 0);
                $totalOwed = $unitCost * $item->quantity_sold;
                $alreadyPaid = floatval($item->settlement_amount ?? 0);
                return max(0, $totalOwed - $alreadyPaid);
            });

        $metrics = [
            // Outward Consignment (Issued to dealer)
            'items_taken' => (int)$outwardItems->clone()->sum('quantity'),
            'items_sold' => (int)$outwardItems->clone()->sum('quantity_sold'),
            'items_returned' => (int)$outwardItems->clone()->sum('quantity_returned'),
            'still_out' => (int)$outwardItems->clone()->where('status', 'Pending')->sum(DB::raw('quantity - quantity_sold - quantity_returned')),
            'sales_value' => (float)$outwardItems->clone()->sum(DB::raw('dealer_price * quantity_sold')),
            'dealer_owes_us' => $dealerOwesUs,

            // Inward Consignment (Sourced from dealer)
            'inward_total' => (int)$inwardItems->clone()->sum('quantity'),
            'inward_sold' => (int)$inwardItems->clone()->sum('quantity_sold'),
            'inward_pending' => (int)$inwardItems->clone()->sum(DB::raw('quantity - quantity_sold - quantity_returned')),
            'we_owe_dealer' => $weOweDealer,

            'net_balance' => $dealerOwesUs - $weOweDealer,
        ];

        $settings = [
            'shop_name' => \App\Models\Setting::get('shop_name', 'SmartPOS Kampala'),
            'store_logo' => \App\Models\Setting::getLogoUrl(),
            'shop_address' => \App\Models\Setting::get('shop_address', '123 Kampala Road, Kampala'),
            'shop_phone' => \App\Models\Setting::get('shop_phone', '+256 700 000 000'),
            'currency_symbol' => \App\Models\Setting::get('currency_symbol', 'UGX'),
            'receipt_footer' => \App\Models\Setting::get('receipt_footer', 'Thank you for shopping with us!'),
            'terms_conditions' => \App\Models\Setting::getTermsConditions(),
        ];

        // 6-Month Trend for this Dealer
        $monthlyTrends = collect(range(5, 0))->map(function ($months) use ($dealer) {
            $date = Carbon::today()->subMonths($months);
            $startOfMonth = $date->copy()->startOfMonth();
            $endOfMonth = $date->copy()->endOfMonth();

            $issuedValue = $dealer->dealerItems()
                ->whereBetween('issued_at', [$startOfMonth, $endOfMonth])
                ->sum('dealer_price');

            $soldValue = $dealer->dealerItems()
                ->where('status', 'Sold')
                ->where(function ($q) use ($startOfMonth, $endOfMonth) {
                    $q->whereBetween('sold_at', [$startOfMonth, $endOfMonth])
                      ->orWhere(function ($q2) use ($startOfMonth, $endOfMonth) {
                          $q2->whereNull('sold_at')
                             ->whereBetween('updated_at', [$startOfMonth, $endOfMonth]);
                      });
                })->sum('dealer_price');

            $returnedValue = $dealer->dealerItems()
                ->where('status', 'Returned')
                ->where(function ($q) use ($startOfMonth, $endOfMonth) {
                    $q->whereBetween('returned_at', [$startOfMonth, $endOfMonth])
                      ->orWhere(function ($q2) use ($startOfMonth, $endOfMonth) {
                          $q2->whereNull('returned_at')
                             ->whereBetween('updated_at', [$startOfMonth, $endOfMonth]);
                      });
                })->sum('dealer_price');

            return [
                'month' => $date->format('M Y'),
                'issued_value' => (float) $issuedValue,
                'sold_value' => (float) $soldValue,
                'returned_value' => (float) $returnedValue,
            ];
        });

        // Efficiency metrics
        $totalTaken = $metrics['items_taken'];
        $totalSold = $metrics['items_sold'];
        $totalReturned = $metrics['items_returned'];

        $sellThroughRate = $totalTaken > 0 ? round(($totalSold / $totalTaken) * 100, 1) : 0;
        $returnRate = $totalTaken > 0 ? round(($totalReturned / $totalTaken) * 100, 1) : 0;

        // Average settlement speed in days
        $settledItems = $dealer->dealerItems()
            ->whereIn('status', ['Sold', 'Returned'])
            ->get();

        $totalDays = 0;
        $settledCount = 0;
        foreach ($settledItems as $item) {
            $endDate = $item->sold_at ?? $item->returned_at ?? $item->updated_at;
            if ($item->issued_at && $endDate) {
                $days = max(1, Carbon::parse($item->issued_at)->diffInDays(Carbon::parse($endDate)));
                $totalDays += $days;
                $settledCount++;
            }
        }
        $avgDaysToSettle = $settledCount > 0 ? round($totalDays / $settledCount, 1) : 0;

        // On-time rate (% not overdue)
        $overdueCount = $dealer->dealerItems()
            ->where('status', 'Pending')
            ->whereNotNull('expected_return_date')
            ->where('expected_return_date', '<', Carbon::today())
            ->count();
        $totalItems = $dealer->dealerItems()->count();
        $onTimeRate = $totalItems > 0 ? round((($totalItems - $overdueCount) / $totalItems) * 100, 1) : 100;

        $analytics = [
            'sell_through_rate' => $sellThroughRate,
            'return_rate' => $returnRate,
            'avg_days_to_settle' => $avgDaysToSettle,
            'on_time_rate' => $onTimeRate,
            'overdue_count' => $overdueCount,
        ];

        // Top moving product models for this dealer
        $topProducts = $dealer->dealerItems
            ->groupBy(function ($item) {
                if ($item->type === 'serialized' && $item->deviceImei && $item->deviceImei->product) {
                    $brand = $item->deviceImei->product->brand->name ?? '';
                    return trim($brand . ' ' . $item->deviceImei->product->model_name);
                } elseif ($item->product) {
                    $brand = $item->product->brand->name ?? '';
                    return trim($brand . ' ' . $item->product->model_name);
                }
                return 'Other Device / Accessory';
            })
            ->map(function ($items, $modelName) {
                return [
                    'model' => $modelName,
                    'issued' => $items->sum('quantity'),
                    'sold' => $items->sum('quantity_sold'),
                    'returned' => $items->sum('quantity_returned'),
                    'revenue' => $items->where('status', 'Sold')->sum('dealer_price'),
                ];
            })
            ->sortByDesc('sold')
            ->values()
            ->take(5);

        $categories = \App\Models\Category::all();
        $brands = \App\Models\Brand::all();
        $products = \App\Models\Product::with(['brand', 'category'])->orderBy('model_name')->get();

        $userActiveDrawer = \App\Models\CashDrawer::where('user_id', auth()->id())
            ->where('status', 'open')
            ->first();
        $activeDrawerCash = $userActiveDrawer ? floatval($userActiveDrawer->calculateExpectedCash()) : 0;
        $paymentAccounts = \App\Models\PaymentAccount::where('is_active', true)->where('is_personal', false)->get(['id', 'name', 'type', 'provider', 'current_balance']);

        return Inertia::render('Dealers/Show', [
            'dealer' => $dealer,
            'metrics' => $metrics,
            'settings' => $settings,
            'monthlyTrends' => $monthlyTrends,
            'analytics' => $analytics,
            'topProducts' => $topProducts,
            'categories' => $categories,
            'brands' => $brands,
            'products' => $products,
            'hasActiveDrawer' => !is_null($userActiveDrawer),
            'activeDrawerCash' => $activeDrawerCash,
            'paymentAccounts' => $paymentAccounts,
        ]);
    }

    public function issue()
    {
        // For the issue item wizard
        $dealers = Dealer::all();
        return Inertia::render('Dealers/Issue', [
            'dealers' => $dealers
        ]);
    }

    public function searchDevice(Request $request)
    {
        $query = $request->input('query');
        
        if (empty($query)) {
            return response()->json([]);
        }

        $searchTerm = '%' . strtolower($query) . '%';

        $serialized = DeviceImei::with(['product.brand'])
            ->where('status', 'In Stock')
            ->where(function($q) use ($searchTerm) {
                $q->whereRaw('LOWER(imei) LIKE ?', [$searchTerm])
                  ->orWhereHas('product', function($q2) use ($searchTerm) {
                      $q2->whereRaw('LOWER(model_name) LIKE ?', [$searchTerm]);
                  });
            })
            ->take(10)
            ->get()
            ->map(function($item) {
                $item->type = 'serialized';
                return $item;
            });

        $bulk = \App\Models\Product::with(['category', 'brand'])
            ->where('type', 'bulk')
            ->where('quantity', '>', 0)
            ->where(function($q) use ($searchTerm) {
                $q->whereRaw('LOWER(model_name) LIKE ?', [$searchTerm])
                  ->orWhereRaw('LOWER(sku) LIKE ?', [$searchTerm]);
            })
            ->take(10)
            ->get()
            ->map(function($item) {
                $item->type = 'bulk';
                return $item;
            });
            
        return response()->json(collect([...$serialized, ...$bulk])->take(15));
    }

    public function storeIssue(Request $request)
    {
        // Check if multi-item batch request with at least one item
        if ($request->filled('items') && is_array($request->input('items')) && count($request->input('items')) > 0) {
            $validated = $request->validate([
                'dealer_id' => 'required|exists:dealers,id',
                'expected_return_date' => 'nullable|date',
                'notes' => 'nullable|string',
                'items' => 'required|array|min:1',
                'items.*.type' => 'required|in:serialized,bulk',
                'items.*.device_imei_id' => 'nullable|exists:device_imeis,id',
                'items.*.product_id' => 'nullable|exists:products,id',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.dealer_price' => 'required|numeric|min:0',
                'items.*.notes' => 'nullable|string'
            ]);

            try {
                \App\Services\DatabaseSequenceService::syncTable('products');
                \App\Services\DatabaseSequenceService::syncTable('device_imeis');
                \App\Services\DatabaseSequenceService::syncTable('dealer_items');

                DB::beginTransaction();

                foreach ($validated['items'] as $itemData) {
                    $retailPrice = 0;
                    if ($itemData['type'] === 'serialized') {
                        $device = DeviceImei::findOrFail($itemData['device_imei_id']);
                        if ($device->status !== 'In Stock') {
                            throw new \Exception("Device {$device->imei} is not currently in stock.");
                        }
                        $device->update(['status' => 'With Dealer']);
                        $retailPrice = $device->selling_price ?? $device->cost_price;
                        $itemData['quantity'] = 1;
                    } else {
                        $product = \App\Models\Product::findOrFail($itemData['product_id']);
                        if ($product->quantity < $itemData['quantity']) {
                            throw new \Exception("Only {$product->quantity} of {$product->model_name} left in stock.");
                        }
                        $product->decrement('quantity', $itemData['quantity']);
                        $retailPrice = $product->selling_price ?? $product->cost_price;
                    }

                    DealerItem::create([
                        'dealer_id' => $validated['dealer_id'],
                        'direction' => 'outward',
                        'type' => $itemData['type'],
                        'device_imei_id' => $itemData['type'] === 'serialized' ? $itemData['device_imei_id'] : null,
                        'product_id' => $itemData['type'] === 'bulk' ? $itemData['product_id'] : null,
                        'quantity' => $itemData['quantity'],
                        'retail_price' => $retailPrice,
                        'dealer_price' => $itemData['dealer_price'],
                        'user_id' => auth()->id(),
                        'issued_at' => now(),
                        'expected_return_date' => $validated['expected_return_date'],
                        'status' => 'Pending',
                        'notes' => $itemData['notes'] ?? $validated['notes'] ?? null
                    ]);
                }

                DB::commit();

                $count = count($validated['items']);
                return redirect()->back()->with('success', "{$count} items issued to dealer in batch successfully.");
            } catch (\Exception $e) {
                DB::rollBack();
                \Log::error('Batch storeIssue error: ' . $e->getMessage());
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Error issuing items: ' . $e->getMessage()
                ]);
            }
        }

        // Single item fallback
        $validated = $request->validate([
            'dealer_id' => 'required|exists:dealers,id',
            'type' => 'required|in:serialized,bulk',
            'device_imei_id' => 'nullable|exists:device_imeis,id',
            'product_id' => 'nullable|exists:products,id',
            'quantity' => 'required|integer|min:1',
            'dealer_price' => 'required|numeric|min:0',
            'expected_return_date' => 'nullable|date',
            'notes' => 'nullable|string'
        ]);

        try {
            DB::beginTransaction();

            $retailPrice = 0;

            if ($validated['type'] === 'serialized') {
                $device = DeviceImei::findOrFail($validated['device_imei_id']);
                if ($device->status !== 'In Stock') {
                    return redirect()->back()->with('error', 'Device is not currently in stock.');
                }
                $device->update(['status' => 'With Dealer']);
                $retailPrice = $device->selling_price ?? $device->cost_price;
                $validated['quantity'] = 1;
            } else {
                $product = \App\Models\Product::findOrFail($validated['product_id']);
                if ($product->quantity < $validated['quantity']) {
                    return redirect()->back()->with('error', "Only {$product->quantity} left in stock.");
                }
                $product->decrement('quantity', $validated['quantity']);
                $retailPrice = $product->selling_price ?? $product->cost_price;
            }

            DealerItem::create([
                'dealer_id' => $validated['dealer_id'],
                'direction' => 'outward',
                'type' => $validated['type'],
                'device_imei_id' => $validated['type'] === 'serialized' ? $validated['device_imei_id'] : null,
                'product_id' => $validated['type'] === 'bulk' ? $validated['product_id'] : null,
                'quantity' => $validated['quantity'],
                'retail_price' => $retailPrice,
                'dealer_price' => $validated['dealer_price'],
                'user_id' => auth()->id(),
                'issued_at' => now(),
                'expected_return_date' => $validated['expected_return_date'],
                'status' => 'Pending',
                'notes' => $validated['notes']
            ]);

            DB::commit();

            if (url()->previous() === route('dealers.issue')) {
                return redirect()->route('dealers.dashboard')->with('success', 'Item(s) issued to dealer successfully.');
            }

            return redirect()->back()->with('success', 'Item(s) issued to dealer successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error issuing item: ' . $e->getMessage());
        }
    }

    public function storeInward(Request $request)
    {
        // Check if multi-item batch request with at least one item
        if ($request->filled('items') && is_array($request->input('items')) && count($request->input('items')) > 0) {
            $validated = $request->validate([
                'dealer_id' => 'required|exists:dealers,id',
                'notes' => 'nullable|string',
                'items' => 'required|array|min:1',
                'items.*.type' => 'required|in:serialized,bulk',
                'items.*.product_id' => 'nullable|exists:products,id',
                'items.*.category_id' => 'nullable|exists:categories,id',
                'items.*.brand_id' => 'nullable|exists:brands,id',
                'items.*.model_name' => 'nullable|string|max:255',
                'items.*.imei_number' => 'nullable|string|max:255',
                'items.*.condition' => 'nullable|string',
                'items.*.storage_capacity' => 'nullable|string|max:50',
                'items.*.color' => 'nullable|string|max:50',
                'items.*.wholesale_cost' => 'required|numeric|min:0',
                'items.*.retail_price' => 'required|numeric|min:0',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.notes' => 'nullable|string',
            ]);

            try {
                \App\Services\DatabaseSequenceService::syncTable('products');
                \App\Services\DatabaseSequenceService::syncTable('device_imeis');
                \App\Services\DatabaseSequenceService::syncTable('dealer_items');

                DB::beginTransaction();

                foreach ($validated['items'] as $itemData) {
                    $product = null;
                    if (!empty($itemData['product_id'])) {
                        $product = \App\Models\Product::findOrFail($itemData['product_id']);
                    } else {
                        $cleanModelName = trim(preg_replace('/\s+/', ' ', $itemData['model_name'] ?? ''));
                        $query = \App\Models\Product::query();
                        if (!empty($itemData['brand_id'])) {
                            $query->where('brand_id', $itemData['brand_id']);
                        }
                        $existingProduct = $query->whereRaw('LOWER(TRIM(model_name)) = ?', [strtolower($cleanModelName)])->first();

                        if ($existingProduct) {
                            $product = $existingProduct;
                        } else {
                            $product = \App\Models\Product::create([
                                'category_id' => $itemData['category_id'],
                                'brand_id' => $itemData['brand_id'],
                                'model_name' => $cleanModelName,
                                'type' => $itemData['type'],
                                'cost_price' => $itemData['wholesale_cost'],
                                'selling_price' => $itemData['retail_price'],
                                'quantity' => 0,
                            ]);
                        }
                    }

                    $deviceImei = null;
                    if ($itemData['type'] === 'serialized') {
                        if (empty($itemData['imei_number'])) {
                            throw new \Exception("IMEI number required for serialized device ({$product->model_name}).");
                        }
                        $existing = DeviceImei::where('imei', $itemData['imei_number'])->first();
                        if ($existing && $existing->status === 'In Stock') {
                            throw new \Exception("Device IMEI {$itemData['imei_number']} already exists in shop inventory.");
                        }
                        if ($existing) {
                            $existing->update([
                                'product_id' => $product->id,
                                'status' => 'In Stock',
                                'condition' => $itemData['condition'] ?? 'Brand New',
                                'cost_price' => $itemData['wholesale_cost'],
                                'selling_price' => $itemData['retail_price'],
                            ]);
                            $deviceImei = $existing;
                        } else {
                            $deviceImei = DeviceImei::create([
                                'product_id' => $product->id,
                                'imei' => $itemData['imei_number'],
                                'condition' => $itemData['condition'] ?? 'Brand New',
                                'cost_price' => $itemData['wholesale_cost'],
                                'selling_price' => $itemData['retail_price'],
                                'status' => 'In Stock',
                                'storage_capacity' => $itemData['storage_capacity'] ?? null,
                                'color' => $itemData['color'] ?? null,
                            ]);
                        }
                    } else {
                        $product->increment('quantity', $itemData['quantity']);
                    }

                    DealerItem::create([
                        'dealer_id' => $validated['dealer_id'],
                        'direction' => 'inward',
                        'product_id' => $product->id,
                        'device_imei_id' => $deviceImei ? $deviceImei->id : null,
                        'type' => $itemData['type'],
                        'quantity' => $itemData['type'] === 'serialized' ? 1 : $itemData['quantity'],
                        'quantity_sold' => 0,
                        'quantity_returned' => 0,
                        'wholesale_cost' => $itemData['wholesale_cost'],
                        'retail_price' => $itemData['retail_price'],
                        'dealer_price' => $itemData['wholesale_cost'],
                        'user_id' => auth()->id(),
                        'issued_at' => now(),
                        'status' => 'Pending',
                        'settlement_status' => 'unsettled',
                        'notes' => $itemData['notes'] ?? $validated['notes'] ?? null,
                    ]);
                }

                DB::commit();
                $count = count($validated['items']);
                return redirect()->back()->with('success', "{$count} items received from dealer into inventory successfully in batch.");
            } catch (\Exception $e) {
                DB::rollBack();
                \Log::error('Batch storeInward error: ' . $e->getMessage());
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Error receiving items: ' . $e->getMessage()
                ]);
            }
        }

        // Single item fallback
        $validated = $request->validate([
            'dealer_id' => 'required|exists:dealers,id',
            'type' => 'required|in:serialized,bulk',
            'product_id' => 'nullable|exists:products,id',
            'category_id' => 'required_without:product_id|nullable|exists:categories,id',
            'brand_id' => 'required_without:product_id|nullable|exists:brands,id',
            'model_name' => 'required_without:product_id|nullable|string|max:255',
            'imei_number' => 'nullable|string|max:255',
            'condition' => 'nullable|string|in:Brand New,Refurbished,Used Grade A,Used Grade B',
            'storage_capacity' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:50',
            'wholesale_cost' => 'required|numeric|min:0',
            'retail_price' => 'required|numeric|min:0',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        try {
            \App\Services\DatabaseSequenceService::syncTable('products');
            \App\Services\DatabaseSequenceService::syncTable('device_imeis');
            \App\Services\DatabaseSequenceService::syncTable('dealer_items');

            DB::beginTransaction();

            $product = null;
            if (!empty($validated['product_id'])) {
                $product = \App\Models\Product::findOrFail($validated['product_id']);
            } else {
                // Safeguard against duplicates: check if this model already exists under the brand (case-insensitive & trimmed)
                $cleanModelName = trim(preg_replace('/\s+/', ' ', $validated['model_name'] ?? ''));
                $existingProduct = null;

                if ($cleanModelName !== '') {
                    $query = \App\Models\Product::query();
                    if (!empty($validated['brand_id'])) {
                        $query->where('brand_id', $validated['brand_id']);
                    }
                    $existingProduct = $query->whereRaw('LOWER(TRIM(model_name)) = ?', [strtolower($cleanModelName)])->first();
                }

                if ($existingProduct) {
                    $product = $existingProduct;
                } else {
                    $product = \App\Models\Product::create([
                        'category_id' => $validated['category_id'],
                        'brand_id' => $validated['brand_id'],
                        'model_name' => $cleanModelName,
                        'type' => $validated['type'],
                        'cost_price' => $validated['wholesale_cost'],
                        'selling_price' => $validated['retail_price'],
                        'quantity' => 0,
                    ]);
                }
            }

            $deviceImei = null;
            if ($validated['type'] === 'serialized') {
                if (empty($validated['imei_number'])) {
                    return redirect()->back()->with('error', 'IMEI/Serial number is required for serialized devices.');
                }

                $existing = DeviceImei::where('imei', $validated['imei_number'])->first();
                if ($existing) {
                    if ($existing->status === 'In Stock') {
                        return redirect()->back()->with('error', 'Device IMEI ' . $validated['imei_number'] . ' is already In Stock.');
                    }
                    $existing->update([
                        'product_id' => $product->id,
                        'cost_price' => $validated['wholesale_cost'],
                        'initial_cost_price' => $validated['wholesale_cost'],
                        'refurbishment_cost' => 0,
                        'selling_price' => $validated['retail_price'],
                        'status' => 'In Stock',
                        'condition' => $validated['condition'] ?? 'Brand New',
                        'storage_capacity' => $validated['storage_capacity'] ?? $existing->storage_capacity,
                        'color' => $validated['color'] ?? $existing->color,
                    ]);
                    $deviceImei = $existing;
                } else {
                    $deviceImei = DeviceImei::create([
                        'product_id' => $product->id,
                        'imei' => $validated['imei_number'],
                        'cost_price' => $validated['wholesale_cost'],
                        'selling_price' => $validated['retail_price'],
                        'status' => 'In Stock',
                        'condition' => $validated['condition'] ?? 'Brand New',
                        'storage_capacity' => $validated['storage_capacity'] ?? null,
                        'color' => $validated['color'] ?? null,
                    ]);
                }
            } else {
                $product->increment('quantity', $validated['quantity']);
            }

            DealerItem::create([
                'dealer_id' => $validated['dealer_id'],
                'direction' => 'inward',
                'type' => $validated['type'],
                'device_imei_id' => $deviceImei ? $deviceImei->id : null,
                'product_id' => $product->id,
                'quantity' => $validated['type'] === 'serialized' ? 1 : $validated['quantity'],
                'wholesale_cost' => $validated['wholesale_cost'],
                'retail_price' => $validated['retail_price'],
                'dealer_price' => $validated['wholesale_cost'],
                'user_id' => auth()->id(),
                'issued_at' => now(),
                'status' => 'Pending',
                'notes' => $validated['notes'],
            ]);

            DB::commit();
            return redirect()->back()->with('success', 'Device/stock received from dealer and added to active shop inventory.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error receiving item from dealer: ' . $e->getMessage());
        }
    }

    public function markSold(Request $request, DealerItem $item)
    {
        if ($item->status !== 'Pending') {
            return redirect()->back()->with('error', 'Item is not pending.');
        }

        $validated = $request->validate([
            'payment_method' => 'required|string',
            'customer_name' => 'nullable|string',
            'customer_phone' => 'nullable|string',
            'quantity' => 'required|integer|min:1',
        ]);

        $available = $item->quantity - $item->quantity_sold - $item->quantity_returned;
        if ($validated['quantity'] > $available) {
            return redirect()->back()->with('error', "Cannot sell more than available pending quantity ($available).");
        }

        $activeDrawer = CashDrawer::where('user_id', auth()->id())->where('status', 'open')->first();
        if (!$activeDrawer) {
            return redirect()->back()->with('error', 'You must have an open cash drawer to record a sale.');
        }

        try {
            DB::beginTransaction();

            $customer_id = null;
            if (!empty($validated['customer_name']) || !empty($validated['customer_phone'])) {
                $phone = !empty($validated['customer_phone']) ? $validated['customer_phone'] : ('WALKIN-' . time() . '-' . rand(100, 999));
                $name = !empty($validated['customer_name']) ? $validated['customer_name'] : 'Valued Customer';
                $customer = \App\Models\Customer::firstOrCreate(
                    ['phone' => $phone],
                    ['name' => $name]
                );
                $customer_id = $customer->id;
            }

            $totalPrice = $item->dealer_price * $validated['quantity'];

            $sale = Sale::create([
                'user_id' => auth()->id(),
                'customer_id' => $customer_id,
                'total_amount' => $totalPrice,
                'discount' => 0,
                'final_amount' => $totalPrice,
                'tendered_amount' => $totalPrice,
                'payment_method' => $validated['payment_method'],
                'payment_status' => 'Paid',
                'sale_date' => now(),
                'cash_drawer_id' => $activeDrawer->id,
            ]);

            SaleItem::create([
                'sale_id' => $sale->id,
                'device_imei_id' => $item->type === 'serialized' ? $item->device_imei_id : null,
                'product_id' => $item->type === 'bulk' ? $item->product_id : null,
                'quantity' => $item->type === 'serialized' ? 1 : $validated['quantity'],
                'price' => $item->dealer_price,
                'warranty_months' => $item->type === 'serialized' ? 3 : 0,
            ]);

            if ($item->type === 'serialized' && $item->deviceImei) {
                $item->deviceImei->update(['status' => 'Sold']);
            }
            
            $item->quantity_sold += $validated['quantity'];
            
            if ($item->quantity_sold + $item->quantity_returned >= $item->quantity) {
                $item->status = 'Sold';
                $item->sold_at = now();
            }
            $item->sale_id = $sale->id;
            $item->save();

            // Record Treasury Account Inflow
            if ($sale->payment_status === 'Paid' && $totalPrice > 0) {
                \App\Services\TreasuryService::recordInflow(
                    $sale->payment_method,
                    $totalPrice,
                    'Sale',
                    $sale,
                    "Dealer Consignment Sale #{$sale->id}" . ($item->deviceImei ? " ({$item->deviceImei->imei})" : ''),
                    'POS-' . $sale->id,
                    auth()->id()
                );
            }

            DB::commit();
            return redirect()->back()->with('success', 'Items marked as sold successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error recording sale: ' . $e->getMessage());
        }
    }

    public function markReturned(Request $request, DealerItem $item)
    {
        if ($item->status !== 'Pending') {
            return redirect()->back()->with('error', 'Item is not pending.');
        }

        $validated = $request->validate([
            'notes' => 'nullable|string',
            'quantity' => 'required|integer|min:1'
        ]);

        $available = $item->quantity - $item->quantity_sold - $item->quantity_returned;
        if ($validated['quantity'] > $available) {
            return redirect()->back()->with('error', "Cannot return more than available pending quantity ($available).");
        }

        try {
            DB::beginTransaction();

            if ($item->direction === 'inward') {
                // Returning back to sourcing dealer: remove from active shop stock
                if ($item->type === 'serialized' && $item->deviceImei) {
                    $item->deviceImei->update(['status' => 'Returned']);
                } elseif ($item->type === 'bulk' && $item->product) {
                    $item->product->decrement('quantity', min($item->product->quantity, $validated['quantity']));
                }
            } else {
                // Restocking outward item back to shop active inventory
                if ($item->type === 'serialized' && $item->deviceImei) {
                    $item->deviceImei->update(['status' => 'In Stock']);
                } elseif ($item->type === 'bulk' && $item->product) {
                    $item->product->increment('quantity', $validated['quantity']);
                }
            }
            
            $item->quantity_returned += $validated['quantity'];
            
            if ($item->quantity_sold + $item->quantity_returned >= $item->quantity) {
                $item->status = $item->quantity_sold > 0 ? 'Sold' : 'Returned';
                $item->returned_at = now();
            }

            $noteStr = ($item->direction === 'inward' ? "Returned to sourcing dealer: " : "Restocked into shop: ") . "{$validated['quantity']} items. ";
            if ($validated['notes']) {
                $noteStr .= "Notes: " . $validated['notes'];
            }
            $item->notes = $item->notes ? $item->notes . "\n" . $noteStr : $noteStr;
            $item->save();

            DB::commit();
            $msg = $item->direction === 'inward' 
                ? 'Item(s) returned to sourcing dealer and removed from active shop stock.' 
                : 'Item(s) restocked into shop active inventory successfully.';
            return redirect()->back()->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error returning item: ' . $e->getMessage());
        }
    }

    public function settleInward(Request $request, DealerItem $item)
    {
        if ($item->direction !== 'inward') {
            return redirect()->back()->with('error', 'Only inward consignment items received from dealers can be settled.');
        }

        if ($item->quantity_sold <= 0) {
            return redirect()->back()->with('error', 'No units of this consignment item have been sold yet.');
        }

        $unitCost = floatval($item->wholesale_cost ?? $item->dealer_price ?? 0);
        $totalOwedForSold = $unitCost * $item->quantity_sold;
        $alreadyPaid = floatval($item->settlement_amount ?? 0);
        $remainingOwed = max(0, $totalOwedForSold - $alreadyPaid);

        if ($remainingOwed <= 0) {
            return redirect()->back()->with('error', 'All sold units for this consignment item have already been settled and paid.');
        }

        $validated = $request->validate([
            'payment_method' => 'required|string|in:Cash,Bank Transfer,MTN MoMo,Airtel Money',
            'amount' => 'required|numeric|min:1|max:' . $remainingOwed,
            'notes' => 'nullable|string',
        ]);

        $user = auth()->user();
        $activeDrawer = null;

        if ($validated['payment_method'] === 'Cash') {
            $activeDrawer = \App\Models\CashDrawer::where('user_id', $user->id)
                ->where('status', 'open')
                ->first();

            if (!$activeDrawer) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'payment_method' => 'You must have an open Cash Drawer shift to pay cash to the dealer. Please open a shift first or select Mobile Money / Bank Transfer.'
                ]);
            }

            $availableCash = floatval($activeDrawer->calculateExpectedCash());
            if ($validated['amount'] > $availableCash) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'amount' => 'Insufficient cash in active drawer shift! Available cash is ' . number_format(max(0, $availableCash)) . ' UGX. Please add starting cash float or pay via Mobile Money / Bank Transfer.'
                ]);
            }
        } else {
            $account = \App\Models\PaymentAccount::getForMethod($validated['payment_method']);
            if ($account && $validated['amount'] > floatval($account->current_balance)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'amount' => "Insufficient funds in {$account->name}! Available balance is " . number_format(max(0, $account->current_balance)) . " UGX."
                ]);
            }
        }

        try {
            DB::beginTransaction();

            $dealerName = $item->dealer ? $item->dealer->name : 'Dealer';
            $itemName = $item->type === 'serialized' 
                ? ($item->deviceImei?->product?->model_name ?? 'Device') . ' (IMEI: ' . ($item->deviceImei?->imei ?? 'N/A') . ')'
                : ($item->product?->model_name ?? 'Item');

            $desc = "Consignment Settlement Payout to {$dealerName} for {$itemName} via {$validated['payment_method']}";
            if (!empty($validated['notes'])) {
                $desc .= " - Ref: " . $validated['notes'];
            }

            // Create Expense record for financial reporting
            $isCash = ($validated['payment_method'] === 'Cash');
            $payoutAccount = \App\Models\PaymentAccount::getForMethod($validated['payment_method']);

            $expense = \App\Models\Expense::create([
                'cash_drawer_id' => $isCash ? $activeDrawer?->id : null,
                'payment_account_id' => $payoutAccount?->id,
                'user_id' => $user->id,
                'recorded_by' => $user->id,
                'amount' => $validated['amount'],
                'category' => 'Dealer Settlement',
                'description' => $desc,
                'expense_date' => Carbon::today(),
            ]);

            // Sync with Treasury Service (Debit selected payment account)
            \App\Services\TreasuryService::recordOutflow(
                $validated['payment_method'],
                floatval($validated['amount']),
                'Dealer Settlement',
                $item,
                $desc,
                $validated['notes'] ?? null,
                $user->id
            );

            // Update item settlement status and accumulated payout amount
            $newSettledAmount = $alreadyPaid + floatval($validated['amount']);
            $isFullySettledForCurrentSold = ($newSettledAmount >= $totalOwedForSold);
            $isAllBatchSoldAndSettled = $isFullySettledForCurrentSold && ($item->quantity_sold >= $item->quantity);

            $newStatus = $isAllBatchSoldAndSettled ? 'Settled' : ($isFullySettledForCurrentSold ? 'Settled' : 'Partial');

            $noteEntry = "[" . now()->format('Y-m-d H:i') . "] Paid UGX " . number_format($validated['amount']) . " via " . $validated['payment_method'];
            if (!empty($validated['notes'])) {
                $noteEntry .= " ({$validated['notes']})";
            }

            $item->update([
                'settlement_status' => $newStatus,
                'settled_at' => now(),
                'settlement_method' => $validated['payment_method'],
                'settlement_amount' => $newSettledAmount,
                'settlement_notes' => $item->settlement_notes ? $item->settlement_notes . "\n" . $noteEntry : $noteEntry,
            ]);

            DB::commit();
            return redirect()->back()->with('success', "Consignment payout of UGX " . number_format($validated['amount']) . " to {$dealerName} successfully recorded!");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error recording dealer settlement: ' . $e->getMessage());
        }
    }

    public function updateItem(Request $request, DealerItem $item)
    {
        $validated = $request->validate([
            'dealer_price' => 'nullable|numeric|min:0',
            'wholesale_cost' => 'nullable|numeric|min:0',
            'retail_price' => 'nullable|numeric|min:0',
            'expected_return_date' => 'nullable|date',
            'condition' => 'nullable|string|in:Brand New,Refurbished,Used Grade A,Used Grade B',
            'storage_capacity' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:50',
            'imei_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string'
        ]);

        try {
            DB::beginTransaction();

            $updateData = [
                'notes' => $validated['notes'] ?? $item->notes,
            ];

            if ($item->direction === 'inward') {
                if (isset($validated['wholesale_cost']) && $validated['wholesale_cost'] !== null) {
                    $updateData['wholesale_cost'] = $validated['wholesale_cost'];
                    $updateData['dealer_price'] = $validated['wholesale_cost'];

                    if ($item->quantity_sold > 0) {
                        $totalOwedForSold = floatval($validated['wholesale_cost']) * intval($item->quantity_sold);
                        $alreadyPaid = floatval($item->settlement_amount ?? 0);

                        if ($alreadyPaid >= $totalOwedForSold) {
                            $updateData['settlement_status'] = 'Settled';
                            if (!$item->settled_at) {
                                $updateData['settled_at'] = now();
                            }
                        } elseif ($alreadyPaid > 0) {
                            $updateData['settlement_status'] = 'Partial';
                        } else {
                            $updateData['settlement_status'] = 'Unpaid';
                        }
                    }
                }
                if (isset($validated['retail_price']) && $validated['retail_price'] !== null) {
                    $updateData['retail_price'] = $validated['retail_price'];
                }
            } else {
                // Outward deal
                if (isset($validated['dealer_price']) && $validated['dealer_price'] !== null) {
                    $updateData['dealer_price'] = $validated['dealer_price'];
                }
                if (array_key_exists('expected_return_date', $validated)) {
                    $updateData['expected_return_date'] = $validated['expected_return_date'];
                }
            }

            $item->update($updateData);

            // If this item is linked to a physical DeviceImei (serialized stock)
            if ($item->device_imei_id && $item->direction === 'inward') {
                $deviceImei = DeviceImei::find($item->device_imei_id);
                if ($deviceImei) {
                    $deviceUpdates = [];

                    if (!empty($validated['imei_number']) && $validated['imei_number'] !== $deviceImei->imei) {
                        $duplicate = DeviceImei::where('imei', $validated['imei_number'])
                            ->where('id', '!=', $deviceImei->id)
                            ->exists();
                        if ($duplicate) {
                            DB::rollBack();
                            return redirect()->back()->with('error', 'Device IMEI ' . $validated['imei_number'] . ' already exists on another item.');
                        }
                        $deviceUpdates['imei'] = $validated['imei_number'];
                    }

                    if (isset($validated['wholesale_cost']) && $validated['wholesale_cost'] !== null) {
                        $deviceUpdates['cost_price'] = $validated['wholesale_cost'];
                    }
                    if (isset($validated['retail_price']) && $validated['retail_price'] !== null) {
                        $deviceUpdates['selling_price'] = $validated['retail_price'];
                    }
                    if (!empty($validated['condition'])) {
                        $deviceUpdates['condition'] = $validated['condition'];
                    }
                    if (array_key_exists('storage_capacity', $validated)) {
                        $deviceUpdates['storage_capacity'] = $validated['storage_capacity'];
                    }
                    if (array_key_exists('color', $validated)) {
                        $deviceUpdates['color'] = $validated['color'];
                    }

                    if (!empty($deviceUpdates)) {
                        $deviceImei->update($deviceUpdates);
                    }
                }
            }

            DB::commit();
            return redirect()->back()->with('success', 'Dealer item and inventory details updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error updating dealer item: ' . $e->getMessage());
        }
    }

    public function destroyItem(DealerItem $item)
    {
        if ($item->status !== 'Pending') {
            return redirect()->back()->with('error', 'Only pending consignment transactions can be voided. Sold or returned items cannot be voided.');
        }

        try {
            DB::beginTransaction();

            if ($item->direction === 'inward') {
                // Inward consignment received from dealer into shop:
                // Revert shop inventory
                if ($item->type === 'serialized' && $item->deviceImei) {
                    if ($item->deviceImei->status === 'In Stock') {
                        $item->deviceImei->delete();
                    } else {
                        return redirect()->back()->with('error', 'Cannot void intake: device status has already changed to ' . $item->deviceImei->status);
                    }
                } elseif ($item->type === 'bulk' && $item->product) {
                    $item->product->decrement('quantity', min($item->product->quantity, $item->quantity));
                }
            } else {
                // Outward consignment issued from shop to dealer:
                // Revert by restoring stock back to active inventory
                if ($item->type === 'serialized' && $item->deviceImei) {
                    $item->deviceImei->update(['status' => 'In Stock']);
                } elseif ($item->type === 'bulk' && $item->product) {
                    $item->product->increment('quantity', $item->quantity);
                }
            }

            $item->delete();

            DB::commit();

            return redirect()->back()->with('success', 'Transaction successfully voided and inventory restored to active stock.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error voiding transaction: ' . $e->getMessage());
        }
    }

    public function generateStatement(Dealer $dealer, Request $request)
    {
        $status = $request->query('status', 'all'); // 'all', 'pending', 'sold', 'returned'
        $direction = $request->query('direction', 'all'); // 'all', 'inward', 'outward'
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $outputMode = $request->query('mode', 'download'); // 'download' or 'stream'

        $query = $dealer->dealerItems()
            ->with(['deviceImei.product.brand', 'product.brand', 'user', 'sale']);

        if ($direction !== 'all') {
            if ($direction === 'inward') {
                $query->where('direction', 'inward');
            } else {
                $query->where('direction', '!=', 'inward');
            }
        }

        if ($status !== 'all') {
            if ($status === 'pending') {
                $query->where('status', 'Pending');
            } elseif ($status === 'sold') {
                $query->where('status', 'Sold');
            } elseif ($status === 'returned') {
                $query->where('status', 'Returned');
            }
        }

        if ($startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        }

        if ($endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        $items = $query->orderBy('created_at', 'desc')->get();

        // Inward Consignments Summary
        $inwardTotalCount = $dealer->dealerItems()->where('direction', 'inward')->sum('quantity');
        $inwardPendingCount = $dealer->dealerItems()->where('direction', 'inward')->sum(DB::raw('quantity - quantity_sold - quantity_returned'));
        $inwardSoldCount = $dealer->dealerItems()->where('direction', 'inward')->sum('quantity_sold');
        $inwardSettledAmount = (float) $dealer->dealerItems()->where('direction', 'inward')->sum('settlement_amount');
        $inwardOwedAmount = (float) $dealer->dealerItems()->where('direction', 'inward')
            ->where('quantity_sold', '>', 0)
            ->get()
            ->sum(function ($item) {
                $unitCost = floatval($item->wholesale_cost ?? $item->dealer_price ?? 0);
                $totalOwed = $unitCost * $item->quantity_sold;
                $alreadyPaid = floatval($item->settlement_amount ?? 0);
                return max(0, $totalOwed - $alreadyPaid);
            });

        // Outward Consignments Summary
        $outwardTotalCount = $dealer->dealerItems()->where('direction', '!=', 'inward')->sum('quantity');
        $outwardSoldCount = $dealer->dealerItems()->where('direction', '!=', 'inward')->sum('quantity_sold');
        $outwardReturnedCount = $dealer->dealerItems()->where('direction', '!=', 'inward')->sum('quantity_returned');
        $outwardPendingCount = $dealer->dealerItems()->where('direction', '!=', 'inward')->where('status', 'Pending')->sum(DB::raw('quantity - quantity_sold - quantity_returned'));
        $outwardReceivableAmount = (float) $dealer->dealerItems()->where('direction', '!=', 'inward')
            ->where('status', 'Pending')
            ->sum(DB::raw('dealer_price * (quantity - quantity_sold - quantity_returned)'));

        $summary = [
            'inward_total_count' => $inwardTotalCount,
            'inward_pending_count' => $inwardPendingCount,
            'inward_sold_count' => $inwardSoldCount,
            'inward_settled_amount' => $inwardSettledAmount,
            'inward_owed_amount' => $inwardOwedAmount,
            'outward_total_count' => $outwardTotalCount,
            'outward_sold_count' => $outwardSoldCount,
            'outward_returned_count' => $outwardReturnedCount,
            'outward_pending_count' => $outwardPendingCount,
            'outward_receivable_amount' => $outwardReceivableAmount,
        ];

        $settings = [
            'shop_name' => \App\Models\Setting::get('shop_name', 'SmartPOS Kampala'),
            'store_logo' => \App\Models\Setting::getLogoUrl(),
            'shop_address' => \App\Models\Setting::get('shop_address', '123 Kampala Road, Kampala'),
            'shop_phone' => \App\Models\Setting::get('shop_phone', '+256 700 000 000'),
            'shop_email' => \App\Models\Setting::get('shop_email', 'info@smartpos.com'),
            'currency_symbol' => \App\Models\Setting::get('currency_symbol', 'UGX'),
        ];

        $pdf = Pdf::loadView('pdf.dealer_statement', compact(
            'dealer', 'items', 'summary', 'settings', 'status', 'direction', 'startDate', 'endDate'
        ))->setPaper('a4', 'portrait');

        $filename = 'dealer-statement-' . \Str::slug($dealer->name) . '-' . now()->format('Ymd') . '.pdf';

        if ($outputMode === 'stream') {
            return $pdf->stream($filename);
        }

        return $pdf->download($filename);
    }

    public function generatePayoutVoucher(DealerItem $item, Request $request)
    {
        $item->load(['dealer', 'deviceImei.product.brand', 'product.brand', 'user']);
        $outputMode = $request->query('mode', 'stream');

        $settings = [
            'shop_name' => \App\Models\Setting::get('shop_name', 'SmartPOS Kampala'),
            'store_logo' => \App\Models\Setting::getLogoUrl(),
            'shop_address' => \App\Models\Setting::get('shop_address', '123 Kampala Road, Kampala'),
            'shop_phone' => \App\Models\Setting::get('shop_phone', '+256 700 000 000'),
            'shop_email' => \App\Models\Setting::get('shop_email', 'info@smartpos.com'),
            'currency_symbol' => \App\Models\Setting::get('currency_symbol', 'UGX'),
        ];

        $pdf = Pdf::loadView('pdf.dealer_payout_voucher', compact('item', 'settings'))
            ->setPaper('a4', 'portrait');

        $filename = 'payout-voucher-VCH-' . str_pad($item->id, 5, '0', STR_PAD_LEFT) . '-' . now()->format('Ymd') . '.pdf';

        if ($outputMode === 'download') {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }
}
