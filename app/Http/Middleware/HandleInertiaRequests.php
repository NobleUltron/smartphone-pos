<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => fn () => $request->user()
                    ? $request->user()->only([
                        'id',
                        'name',
                        'email',
                        'phone',
                        'role',
                        'profile_photo_path',
                        'profile_photo_url',
                        'email_verified_at',
                        'two_factor_enabled',
                        'created_at',
                    ])
                    : null,
                'permissions' => fn () => $request->user() ? $request->user()->resolvedPermissions() : [],
            ],
            'permissions' => fn () => [
                'allow_cashier_discounts' => (bool) \App\Models\Setting::get('allow_cashier_discounts', true),
                'allow_cashier_price_overwrites' => (bool) \App\Models\Setting::get('allow_cashier_price_overwrites', true),
                'allow_cashier_dealer_intake' => (bool) \App\Models\Setting::get('allow_cashier_dealer_intake', true),
            ],
            'notifications' => fn () => $this->resolveNotifications($request),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    protected function resolveNotifications(Request $request): array
    {
        $notifications = [];
        $user = $request->user();
        if (!$user) {
            return $notifications;
        }

        $isManager = in_array($user->role, ['admin', 'manager']);
        $today = \Carbon\Carbon::today();

        if ($isManager) {
            // 1. Unclosed cash drawer shift left open from a previous day
            $staleOpenShifts = Cache::remember('notif_stale_open_shifts', 90, function () use ($today) {
                return \App\Models\CashDrawer::where('status', 'open')
                    ->where('opened_at', '<', $today)
                    ->count();
            });
            if ($staleOpenShifts > 0) {
                $notifications[] = [
                    'id' => 'stale-cash-shift',
                    'signature' => "stale-cash-shift:{$staleOpenShifts}",
                    'title' => 'Unclosed Cash Shift',
                    'description' => $staleOpenShifts . ' cash drawer shift(s) from a previous day are still open.',
                    'type' => 'danger',
                    'category' => 'cash',
                    'count' => $staleOpenShifts,
                    'url' => route('cash-drawer.index'),
                    'time' => 'Urgent',
                ];
            }

            // 2. Recent closed shifts with a cash variance (last 3 days)
            $varianceShifts = Cache::remember('notif_cash_variance_shifts', 90, function () {
                return \App\Models\CashDrawer::where('status', 'closed')
                    ->where('closed_at', '>=', \Carbon\Carbon::now()->subDays(3))
                    ->where('difference', '!=', 0)
                    ->count();
            });
            if ($varianceShifts > 0) {
                $notifications[] = [
                    'id' => 'cash-variance',
                    'signature' => "cash-variance:{$varianceShifts}",
                    'title' => 'Cash Drawer Variance',
                    'description' => $varianceShifts . ' recently closed shift(s) recorded a cash discrepancy.',
                    'type' => 'danger',
                    'category' => 'cash',
                    'count' => $varianceShifts,
                    'url' => route('cash-drawer.history'),
                    'time' => 'Last 3 Days',
                ];
            }

            // 3. Overdue customer invoices
            $overdueInvoices = Cache::remember('notif_overdue_invoices', 90, function () use ($today) {
                return \App\Models\Invoice::whereNotIn('status', ['Cancelled', 'Draft'])
                    ->whereIn('payment_status', ['Unpaid', 'Partial', 'Overdue'])
                    ->whereNotNull('due_date')
                    ->where('due_date', '<', $today)
                    ->count();
            });
            if ($overdueInvoices > 0) {
                $notifications[] = [
                    'id' => 'overdue-invoices',
                    'signature' => "overdue-invoices:{$overdueInvoices}",
                    'title' => 'Overdue Invoices',
                    'description' => $overdueInvoices . ' unpaid invoice(s) have passed their due date.',
                    'type' => 'danger',
                    'category' => 'invoices',
                    'count' => $overdueInvoices,
                    'url' => route('invoices.index'),
                    'time' => 'Action Required',
                ];
            }

            // 4. Defective serialized devices
            $defectiveCount = Cache::remember('global_defective_count', 90, function () {
                return \App\Models\DeviceImei::where('status', 'Defective')->count();
            });
            if ($defectiveCount > 0) {
                $notifications[] = [
                    'id' => 'defective',
                    'signature' => "defective:{$defectiveCount}",
                    'title' => 'Defective Devices',
                    'description' => $defectiveCount . ' device(s) are currently marked as defective.',
                    'type' => 'danger',
                    'category' => 'inventory',
                    'count' => $defectiveCount,
                    'url' => route('inventory.index'),
                    'time' => 'Action Required',
                ];
            }

            // 5. Out-of-stock products (0 available)
            $outOfStockCount = Cache::remember('notif_out_of_stock_count', 90, function () {
                return \App\Models\Product::where(function ($query) {
                    $query->where('type', 'bulk')
                          ->where('quantity', '<=', 0);
                })->orWhere(function ($query) {
                    $query->where('type', 'serialized')
                          ->whereRaw("(SELECT COUNT(*) FROM device_imeis WHERE device_imeis.product_id = products.id AND device_imeis.status = 'In Stock') = 0");
                })->count();
            });
            if ($outOfStockCount > 0) {
                $notifications[] = [
                    'id' => 'out-of-stock',
                    'signature' => "out-of-stock:{$outOfStockCount}",
                    'title' => 'Out of Stock',
                    'description' => $outOfStockCount . ' product(s) currently have zero units in stock.',
                    'type' => 'warning',
                    'category' => 'inventory',
                    'count' => $outOfStockCount,
                    'url' => route('inventory.index'),
                    'time' => 'Restock Needed',
                ];
            }

            // 6. Low stock products (1–4 available)
            $totalLowStock = Cache::remember('global_low_stock_count', 90, function () {
                return \App\Models\Product::where(function ($query) {
                    $query->where('type', 'bulk')
                          ->where('quantity', '>', 0)
                          ->where('quantity', '<', 5);
                })->orWhere(function ($query) {
                    $query->where('type', 'serialized')
                          ->whereRaw("(SELECT COUNT(*) FROM device_imeis WHERE device_imeis.product_id = products.id AND device_imeis.status = 'In Stock') BETWEEN 1 AND 4");
                })->count();
            });
            if ($totalLowStock > 0) {
                $notifications[] = [
                    'id' => 'low-stock',
                    'signature' => "low-stock:{$totalLowStock}",
                    'title' => 'Low Stock Alert',
                    'description' => $totalLowStock . ' product(s) are running critically low (under 5 units).',
                    'type' => 'warning',
                    'category' => 'inventory',
                    'count' => $totalLowStock,
                    'url' => route('inventory.index'),
                    'time' => 'Action Required',
                ];
            }

            // 7. Open warranty claims
            $openWarrantyCount = Cache::remember('global_open_warranties_count', 90, function () {
                return \App\Models\WarrantyClaim::whereNotIn('status', ['Completed', 'Resolved', 'Rejected'])->count();
            });
            if ($openWarrantyCount > 0) {
                $notifications[] = [
                    'id' => 'open-warranties',
                    'signature' => "open-warranties:{$openWarrantyCount}",
                    'title' => 'Open Warranty Claims',
                    'description' => $openWarrantyCount . ' warranty claim(s) require attention.',
                    'type' => 'warning',
                    'category' => 'warranties',
                    'count' => $openWarrantyCount,
                    'url' => route('warranties.index'),
                    'time' => 'Pending Review',
                ];
            }
        }

        // 8. Overdue dealer consignment items (all staff)
        $overdueCount = Cache::remember('global_overdue_dealer_items_count', 90, function () use ($today) {
            return \App\Models\DealerItem::where('status', 'Pending')
                ->whereNotNull('expected_return_date')
                ->where('expected_return_date', '<', $today)
                ->count();
        });
        if ($overdueCount > 0) {
            $notifications[] = [
                'id' => 'overdue-dealer-items',
                'signature' => "overdue-dealer-items:{$overdueCount}",
                'title' => 'Overdue Dealer Items',
                'description' => $overdueCount . ' consignment item(s) are past their expected return date.',
                'type' => 'warning',
                'category' => 'dealers',
                'count' => $overdueCount,
                'url' => route('dealers.index'),
                'time' => 'Action Required',
            ];
        }

        // 9. Overdue repairs past expected completion
        $overdueRepairs = Cache::remember('notif_overdue_repairs', 90, function () {
            return \App\Models\Repair::whereIn('status', ['Pending', 'In Progress'])
                ->whereNotNull('expected_completion_date')
                ->where('expected_completion_date', '<', \Carbon\Carbon::now())
                ->count();
        });
        if ($overdueRepairs > 0) {
            $notifications[] = [
                'id' => 'overdue-repairs',
                'signature' => "overdue-repairs:{$overdueRepairs}",
                'title' => 'Overdue Repairs',
                'description' => $overdueRepairs . ' repair ticket(s) are past their estimated completion time.',
                'type' => 'warning',
                'category' => 'repairs',
                'count' => $overdueRepairs,
                'url' => route('repairs.index', ['status' => 'In Progress']),
                'time' => 'Workshop',
            ];
        }

        // 10. Repairs completed & ready for customer pickup
        $readyRepairs = Cache::remember('notif_ready_repairs', 90, function () {
            return \App\Models\Repair::where('status', 'Completed')->count();
        });
        if ($readyRepairs > 0) {
            $notifications[] = [
                'id' => 'ready-repairs',
                'signature' => "ready-repairs:{$readyRepairs}",
                'title' => 'Repairs Ready for Pickup',
                'description' => $readyRepairs . ' completed repair(s) are awaiting customer collection.',
                'type' => 'info',
                'category' => 'repairs',
                'count' => $readyRepairs,
                'url' => route('repairs.index', ['status' => 'Completed']),
                'time' => 'Ready',
            ];
        }

        // 11. Active layaway balances
        $activeLayaways = Cache::remember('notif_active_layaways', 90, function () {
            return \App\Models\Sale::where('payment_status', 'Partial')->count();
        });
        if ($activeLayaways > 0) {
            $notifications[] = [
                'id' => 'active-layaways',
                'signature' => "active-layaways:{$activeLayaways}",
                'title' => 'Active Layaways',
                'description' => $activeLayaways . ' customer layaway(s) have an outstanding balance due.',
                'type' => 'info',
                'category' => 'layaways',
                'count' => $activeLayaways,
                'url' => route('layaways.index'),
                'time' => 'Pending Balance',
            ];
        }

        $priority = ['danger' => 0, 'warning' => 1, 'info' => 2];
        usort($notifications, fn ($a, $b) => ($priority[$a['type']] ?? 3) <=> ($priority[$b['type']] ?? 3));

        return $notifications;
    }
}
