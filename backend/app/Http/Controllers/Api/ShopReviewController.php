<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\SellerOrder;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShopReviewController extends Controller
{
    public function eligibility(Request $request, int $shopId): JsonResponse
    {
        $validated = $request->validate([
            'seller_order_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $shop = Shop::query()
            ->where('status', 'active')
            ->whereNull('suspended_at')
            ->findOrFail($shopId);
        $userId = $request->user()->id;

        if (isset($validated['seller_order_id'])) {
            $sellerOrder = SellerOrder::query()
                ->whereKey($validated['seller_order_id'])
                ->where('shop_id', $shop->id)
                ->whereHas('order', fn ($order) => $order->where('user_id', $userId))
                ->firstOrFail();
            $alreadyReviewed = Review::query()
                ->where('seller_order_id', $sellerOrder->id)
                ->where('reviewer_user_id', $userId)
                ->exists();

            return response()->json([
                'can_review' => $shop->user_id !== $userId
                    && $sellerOrder->status === 'completed'
                    && ! $alreadyReviewed,
                'already_reviewed' => $alreadyReviewed,
                'seller_order_id' => $sellerOrder->id,
            ]);
        }

        $alreadyReviewed = Review::query()
            ->where('shop_id', $shop->id)
            ->where('reviewer_user_id', $userId)
            ->whereNull('listing_id')
            ->exists();
        $sellerOrderId = $alreadyReviewed || $shop->user_id === $userId
            ? null
            : SellerOrder::query()
                ->where('shop_id', $shop->id)
                ->where('status', 'completed')
                ->whereHas('order', fn ($order) => $order->where('user_id', $userId))
                ->whereDoesntHave('reviews', fn ($reviews) => $reviews
                    ->where('reviewer_user_id', $userId)
                    ->whereNull('listing_id'))
                ->orderBy('id')
                ->value('id');

        return response()->json([
            'can_review' => $sellerOrderId !== null,
            'already_reviewed' => $alreadyReviewed,
            'seller_order_id' => $sellerOrderId,
        ]);
    }

    public function store(Request $request, int $shopId): JsonResponse
    {
        $validated = $request->validate([
            'seller_order_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = DB::transaction(function () use ($request, $shopId, $validated) {
            $shop = Shop::query()
                ->where('status', 'active')
                ->whereNull('suspended_at')
                ->lockForUpdate()
                ->find($shopId);

            if (! $shop) {
                return 'shop_unavailable';
            }

            if ($shop->user_id === $request->user()->id) {
                return 'not_eligible';
            }

            $sellerOrder = SellerOrder::query()
                ->whereKey($validated['seller_order_id'])
                ->where('shop_id', $shop->id)
                ->where('status', 'completed')
                ->whereHas('order', fn ($order) => $order->where('user_id', $request->user()->id))
                ->lockForUpdate()
                ->first();

            if (! $sellerOrder) {
                return 'not_eligible';
            }

            $alreadyReviewed = Review::query()
                ->where('seller_order_id', $sellerOrder->id)
                ->where('reviewer_user_id', $request->user()->id)
                ->exists();

            if ($alreadyReviewed) {
                return 'already_reviewed';
            }

            return Review::query()->create([
                'seller_order_id' => $sellerOrder->id,
                'reviewer_user_id' => $request->user()->id,
                'shop_id' => $shop->id,
                'listing_id' => null,
                'rating' => $validated['rating'],
                'comment' => $validated['comment'] ?? null,
                'status' => 'published',
            ]);
        });

        if ($result === 'shop_unavailable') {
            return response()->json(['message' => 'Toko tidak tersedia.'], 404);
        }

        if ($result === 'not_eligible') {
            return response()->json([
                'message' => 'Rating toko hanya dapat diberikan setelah pesanan selesai.',
            ], 422);
        }

        if ($result === 'already_reviewed') {
            return response()->json(['message' => 'Kamu sudah memberi rating untuk toko ini.'], 409);
        }

        return response()->json([
            'message' => 'Rating toko berhasil dikirim.',
            'review' => $result,
        ], 201);
    }
}
