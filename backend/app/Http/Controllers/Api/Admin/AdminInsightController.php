<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminInsightController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $to = $validated['to'] ?? now()->toDateString();
        $from = $validated['from'] ?? now()->subDays(29)->toDateString();
        $dateRange = [$from.' 00:00:00', $to.' 23:59:59'];

        $paidOrders = DB::table('orders')
            ->where('payment_status', 'paid')
            ->whereBetween('created_at', $dateRange);
        $monthExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m')";
        $customerGrowth = DB::table('users')
            ->where('role', 'member')
            ->whereBetween('created_at', $dateRange)
            ->selectRaw($monthExpression.' as period')
            ->selectRaw('COUNT(*) as new_customers')
            ->groupBy('period')
            ->orderBy('period')
            ->get();
        $overview = [
            'paid_order_count' => (int) (clone $paidOrders)->count(),
            'paid_sales_total' => (float) (clone $paidOrders)->sum('grand_total'),
            'unique_customers' => (int) (clone $paidOrders)->distinct()->count('user_id'),
            'new_accounts' => (int) DB::table('users')
                ->where('role', 'member')
                ->whereBetween('created_at', $dateRange)
                ->count(),
        ];

        $topListings = DB::table('order_items')
            ->join('seller_orders', 'seller_orders.id', '=', 'order_items.seller_order_id')
            ->join('orders', 'orders.id', '=', 'seller_orders.order_id')
            ->leftJoin('shops', 'shops.id', '=', 'seller_orders.shop_id')
            ->where('seller_orders.status', 'completed')
            ->where('orders.payment_status', 'paid')
            ->whereBetween('orders.created_at', $dateRange)
            ->select([
                'order_items.listing_id',
                'order_items.listing_title',
                'seller_orders.shop_id',
                'shops.name as shop_name',
            ])
            ->selectRaw('SUM(order_items.quantity) as sold_quantity')
            ->selectRaw('SUM(order_items.subtotal) as sales_amount')
            ->groupBy(
                'order_items.listing_id',
                'order_items.listing_title',
                'seller_orders.shop_id',
                'shops.name'
            )
            ->orderByDesc('sold_quantity')
            ->limit(10)
            ->get();

        $topShops = DB::table('seller_orders')
            ->join('orders', 'orders.id', '=', 'seller_orders.order_id')
            ->leftJoin('shops', 'shops.id', '=', 'seller_orders.shop_id')
            ->where('seller_orders.status', 'completed')
            ->where('orders.payment_status', 'paid')
            ->whereBetween('orders.created_at', $dateRange)
            ->select([
                'seller_orders.shop_id',
                'shops.name as shop_name',
            ])
            ->selectRaw('COUNT(seller_orders.id) as completed_orders')
            ->selectRaw('SUM(seller_orders.total_amount) as sales_amount')
            ->groupBy('seller_orders.shop_id', 'shops.name')
            ->orderByDesc('sales_amount')
            ->limit(10)
            ->get();

        $sellerGrowth = DB::table('shops')
            ->whereBetween('created_at', $dateRange)
            ->selectRaw($monthExpression.' as period')
            ->selectRaw('COUNT(*) as new_sellers')
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        $walletSummary = DB::table('seller_wallets')
            ->selectRaw('COALESCE(SUM(available_balance), 0) as available_balance')
            ->selectRaw('COALESCE(SUM(pending_balance), 0) as pending_balance')
            ->first();

        $payoutSummary = DB::table('withdrawal_requests')
            ->select('status')
            ->selectRaw('COUNT(*) as request_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as amount')
            ->groupBy('status')
            ->orderBy('status')
            ->get();
        $pendingRefundSummary = DB::table('refunds')
            ->whereIn('status', ['pending', 'processing'])
            ->selectRaw('COUNT(*) as request_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as amount')
            ->first();

        return response()->json([
            'filters' => ['from' => $from, 'to' => $to],
            'overview' => $overview,
            'customer_growth' => $customerGrowth,
            'top_listings' => $topListings,
            'top_shops' => $topShops,
            'seller_growth' => $sellerGrowth,
            'wallets' => [
                'available_balance' => (float) ($walletSummary->available_balance ?? 0),
                'pending_balance' => (float) ($walletSummary->pending_balance ?? 0),
            ],
            'payouts' => $payoutSummary,
            'pending_refunds' => [
                'request_count' => (int) ($pendingRefundSummary->request_count ?? 0),
                'amount' => (float) ($pendingRefundSummary->amount ?? 0),
            ],
        ]);
    }
}
