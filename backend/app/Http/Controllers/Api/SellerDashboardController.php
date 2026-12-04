<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\SellerOrder;
use App\Models\SellerPayoutAccount;
use App\Models\SellerWallet;
use App\Models\WithdrawalRequest;
use App\Models\WithdrawalStatusHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            ->whereHas('order', fn ($query) => $query->whereNotIn('order_type', ['property_booking_fee']))
            ->whereHas('order', fn ($query) => $query->where('payment_status', 'paid'));

        $eligibleSellerOrders = fn ($query) => $query
            ->where('shop_id', $shop->id)
            ->where('status', '!=', 'cancelled')
            ->whereHas('order', fn ($order) => $order->whereNotIn('order_type', ['property_booking_fee']))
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

    public function payouts(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;
        abort_unless($shop?->isAvailable(), 403, 'Pencairan hanya tersedia untuk pemilik toko aktif.');

        $wallet = $shop->wallet()->first();
        $withdrawals = $wallet
            ? WithdrawalRequest::query()
                ->where('wallet_id', $wallet->id)
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn (WithdrawalRequest $withdrawal) => [
                    'id' => $withdrawal->id,
                    'withdrawal_number' => $withdrawal->withdrawal_number,
                    'amount' => (float) $withdrawal->amount,
                    'status' => $withdrawal->status,
                    'processed_at' => $withdrawal->processed_at,
                    'created_at' => $withdrawal->created_at,
                ])
            : collect();

        return response()->json([
            'available_balance' => (float) ($wallet?->available_balance ?? 0),
            'withdrawals' => $withdrawals,
        ]);
    }

    public function requestPayout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'integer', 'min:1000', 'max:1000000000'],
        ]);

        $shop = $request->user()->shop;
        abort_unless($shop?->isAvailable(), 403, 'Pencairan hanya tersedia untuk pemilik toko aktif.');
        $account = SellerPayoutAccount::query()->where('shop_id', $shop->id)->first();
        if (! $account) {
            return response()->json(['message' => 'Tambahkan rekening pencairan terlebih dahulu.'], 422);
        }

        $withdrawal = DB::transaction(function () use ($request, $shop, $account, $validated) {
            $wallet = SellerWallet::query()
                ->where('shop_id', $shop->id)
                ->lockForUpdate()
                ->first();
            $amount = (float) $validated['amount'];
            $availableBalance = (float) ($wallet?->available_balance ?? 0);

            if (! $wallet || $amount > $availableBalance) {
                abort(422, 'Saldo tersedia tidak mencukupi untuk pencairan ini.');
            }

            $activeStatuses = ['pending', 'submitting', 'awaiting_approval', 'approving', 'processing', 'rejecting', 'provider_unknown'];
            $hasActiveRequest = WithdrawalRequest::query()
                ->where('wallet_id', $wallet->id)
                ->whereIn('status', $activeStatuses)
                ->exists();
            if ($hasActiveRequest) {
                abort(409, 'Masih ada pencairan yang sedang diproses. Tunggu sampai selesai.');
            }

            $withdrawal = WithdrawalRequest::query()->create([
                'wallet_id' => $wallet->id,
                'withdrawal_number' => 'WD-'.Str::upper(Str::random(16)),
                'amount' => $amount,
                'currency' => 'IDR',
                'payout_provider' => 'midtrans_iris',
                'destination_type' => 'bank_account',
                'destination_details_encrypted' => [
                    'bank_code' => $account->bank_code,
                    'account_holder' => $account->account_holder,
                    'account_number' => $account->account_number,
                ],
                'status' => 'pending',
                'notes' => 'Permintaan pencairan dari seller.',
            ]);

            WithdrawalStatusHistory::query()->create([
                'withdrawal_request_id' => $withdrawal->id,
                'actor_user_id' => $request->user()->id,
                'old_status' => null,
                'new_status' => 'pending',
                'note' => 'Seller mengajukan pencairan saldo.',
            ]);

            return $withdrawal;
        });

        return response()->json([
            'message' => 'Permintaan pencairan dikirim dan menunggu persetujuan admin.',
            'withdrawal' => [
                'id' => $withdrawal->id,
                'withdrawal_number' => $withdrawal->withdrawal_number,
                'amount' => (float) $withdrawal->amount,
                'status' => $withdrawal->status,
                'created_at' => $withdrawal->created_at,
            ],
        ], 201);
    }
}
