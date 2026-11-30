<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\SellerOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SellerDashboardController extends Controller
{
    public function heartbeat(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;

        if (! $shop || ! $shop->isAvailable()) {
            return response()->json(['online' => false]);
        }

        $shop->forceFill([
            'owner_last_seen_at' => now(),
        ])->save();

        return response()->json(['online' => true]);
    }

    public function insights(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;

        if (! $shop || ! $shop->isAvailable()) {
            abort(403, 'Insight hanya tersedia untuk pemilik toko aktif.');
        }

        $paidOrders = SellerOrder::query()
            ->where('shop_id', $shop->id)
            ->where('status', '!=', 'cancelled')
            ->whereHas('order', fn ($query) => $query->where('payment_status', 'paid'));

        $eligibleSellerOrders = fn ($query) => $query
            ->where('shop_id', $shop->id)
            ->where('status', '!=', 'cancelled')
            ->whereHas('order', fn ($order) => $order->where('payment_status', 'paid'));

        $itemsSold = OrderItem::query()
            ->whereHas('sellerOrder', $eligibleSellerOrders)
            ->sum('quantity');

        $topItems = OrderItem::query()
            ->select(['listing_id', 'listing_type', 'listing_title'])
            ->selectRaw(
                'SUM(order_items.quantity) as quantity_sold, SUM(order_items.subtotal) as sales_amount'
            )
            ->whereHas('sellerOrder', $eligibleSellerOrders)
            ->groupBy('listing_id', 'listing_type', 'listing_title')
            ->orderByDesc('quantity_sold')
            ->limit(5)
            ->get();

        $wallet = $shop->wallet()->first();

        $settledIncome = $wallet
            ? $wallet->ledgerEntries()
                ->where('entry_type', 'seller_order_settlement')
                ->where('balance_bucket', 'available')
                ->where('direction', 'credit')
                ->sum('amount')
            : 0;

        $availableBalance = (float) ($wallet?->available_balance ?? 0);

        return response()->json([
            'listing_summary' => [
                'products' => $shop->listings()
                    ->where('type', 'product')
                    ->where('status', 'active')
                    ->count(),
                'services' => $shop->listings()
                    ->where('type', 'service')
                    ->where('status', 'active')
                    ->count(),
            ],
            'sales' => [
                'paid_order_count' => (clone $paidOrders)->count(),
                'paid_sales_total' => (float) (clone $paidOrders)->sum('total_amount'),
                'items_sold' => (int) $itemsSold,
                'completed_order_count' => (clone $paidOrders)
                    ->where('status', 'completed')
                    ->count(),
            ],
            'income' => [
                'settled_total' => (float) $settledIncome,
                'available_balance' => $availableBalance,
            ],
            'top_items' => $topItems,
        ]);
    }
}
