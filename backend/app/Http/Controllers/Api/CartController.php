<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $cart = $request->user()->cart()->firstOrCreate(['user_id' => $request->user()->id]);
        $items = $cart->items()
            ->whereHas('listing', fn ($listing) => $listing
                ->where('status', 'active')
                ->whereHas('shop', fn ($shop) => $shop
                    ->where('status', 'active')
                    ->whereNull('suspended_at')))
            ->orderBy('id')
            ->with([
                'listing.shop:id,name,slug,status',
                'listing.category:id,name,slug',
                'listing.images',
                'listing.productDetail',
                'listing.serviceDetail',
                'variant',
            ])
            ->get();

        $subtotal = $items->sum(fn ($item) => (float) $item->listing->price * $item->quantity);

        return response()->json([
            'items' => $items->values(),
            'subtotal' => $subtotal,
            'count' => $items->sum('quantity'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'listing_id' => ['required', 'integer', 'exists:listings,id'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'variant_id' => ['nullable', 'integer', 'exists:listing_variants,id'],
        ]);

        $listing = Listing::query()
            ->whereKey($validated['listing_id'])
            ->where('status', 'active')
            ->whereHas('shop', fn ($shop) => $shop
                ->where('status', 'active')
                ->whereNull('suspended_at'))
            ->with(['productDetail', 'serviceDetail', 'variants'])
            ->first();

        if (! $listing) {
            throw ValidationException::withMessages([
                'listing_id' => ['Produk atau layanan tidak tersedia.'],
            ]);
        }

        $variant = isset($validated['variant_id'])
            ? $listing->variants->firstWhere('id', $validated['variant_id'])
            : null;
        if ($listing->variants->isNotEmpty() && ! $variant) {
            throw ValidationException::withMessages([
                'variant_id' => ['Pilih ukuran atau warna yang tersedia sebelum menambahkan produk.'],
            ]);
        }
        if (isset($validated['variant_id']) && ! $variant) {
            throw ValidationException::withMessages([
                'variant_id' => ['Varian tidak sesuai dengan produk ini.'],
            ]);
        }

        if ($listing->type === 'product' && (! $listing->productDetail || ($variant?->stock ?? $listing->productDetail->stock) < 1)) {
            throw ValidationException::withMessages([
                'listing_id' => ['Stok produk habis.'],
            ]);
        }

        $cart = $request->user()->cart()->firstOrCreate(['user_id' => $request->user()->id]);
        $quantity = $validated['quantity'] ?? 1;

        if ($listing->type === 'product' && ($variant?->stock ?? $listing->productDetail->stock) < $quantity) {
            throw ValidationException::withMessages([
                'quantity' => ['Jumlah melebihi stok yang tersedia.'],
            ]);
        }

        DB::transaction(function () use ($cart, $listing, $quantity, $variant) {
            $shop = Shop::query()->lockForUpdate()->find($listing->shop_id);
            if (! $shop?->isAvailable()) {
                throw ValidationException::withMessages([
                    'listing_id' => ['Produk atau layanan tidak tersedia.'],
                ]);
            }

            $lockedVariant = $variant
                ? $listing->variants()->lockForUpdate()->findOrFail($variant->id)
                : null;
            $variantKey = $lockedVariant ? 'variant-'.$lockedVariant->id : 'default';
            $availableStock = $lockedVariant?->stock ?? $listing->productDetail?->stock;
            $item = $cart->items()
                ->where('listing_id', $listing->id)
                ->where('variant_key', $variantKey)
                ->lockForUpdate()
                ->first();
            $nextQuantity = ($item?->quantity ?? 0) + $quantity;

            if ($listing->type === 'service' && $nextQuantity !== 1) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah layanan harus satu.'],
                ]);
            }

            if ($nextQuantity > 100 || ($listing->type === 'product' && $nextQuantity > $availableStock)) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah melebihi stok varian yang tersedia.'],
                ]);
            }

            $cart->items()->updateOrCreate(
                [
                    'listing_id' => $listing->id,
                    'variant_key' => $variantKey,
                ],
                [
                    'variant_id' => $lockedVariant?->id,
                    'quantity' => $nextQuantity,
                ]
            );
        });

        return $this->index($request);
    }

    public function update(Request $request, int $itemId): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $cart = $request->user()->cart()->first();
        $item = $cart?->items()->with('listing.shop', 'listing.productDetail', 'variant')->find($itemId);

        if (! $item || ! $item->listing || $item->listing->status !== 'active' || ! $item->listing->shop?->isAvailable()) {
            throw ValidationException::withMessages([
                'item_id' => ['Produk atau layanan tidak tersedia.'],
            ]);
        }

        if ($item->listing->type === 'service' && $validated['quantity'] !== 1) {
            throw ValidationException::withMessages([
                'quantity' => ['Jumlah layanan harus satu.'],
            ]);
        }

        $availableStock = $item->variant?->stock ?? $item->listing->productDetail?->stock;
        if ($item->listing->type === 'product' && $validated['quantity'] > $availableStock) {
            throw ValidationException::withMessages([
                'quantity' => ['Jumlah melebihi stok varian yang tersedia.'],
            ]);
        }

        DB::transaction(function () use ($item, $validated) {
            $shop = Shop::query()->lockForUpdate()->find($item->listing->shop_id);
            if (! $shop?->isAvailable()) {
                throw ValidationException::withMessages([
                    'item_id' => ['Produk atau layanan tidak tersedia.'],
                ]);
            }

            $lockedItem = $item->newQuery()->lockForUpdate()->findOrFail($item->id);
            $lockedVariant = $lockedItem->variant_id
                ? $item->variant()->lockForUpdate()->firstOrFail()
                : null;
            $availableStock = $lockedVariant?->stock ?? $item->listing->productDetail?->stock;
            if ($item->listing->type === 'product' && $validated['quantity'] > $availableStock) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah melebihi stok varian yang tersedia.'],
                ]);
            }

            $lockedItem->update(['quantity' => $validated['quantity']]);
        });

        return $this->index($request);
    }

    public function destroy(Request $request, int $itemId): JsonResponse
    {
        $cart = $request->user()->cart()->first();
        $cart?->items()->whereKey($itemId)->delete();

        return $this->index($request);
    }

    public function clear(Request $request): JsonResponse
    {
        $cart = $request->user()->cart()->first();
        $cart?->items()->delete();

        return $this->index($request);
    }
}
