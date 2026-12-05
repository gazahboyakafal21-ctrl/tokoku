<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Listing;
use App\Services\ManualShippingRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ShippingQuoteController extends Controller
{
    public function quote(
        Request $request,
        ManualShippingRateService $manualShipping
    ): JsonResponse {
        $validated = $request->validate([
            'address_id' => ['required', 'integer'],
            'listing_id' => ['nullable', 'integer'],
            'variant_id' => ['nullable', 'integer', 'exists:listing_variants,id'],
            'quantity' => ['required_with:listing_id', 'integer', 'min:1', 'max:100'],
        ]);

        $address = $request->user()->addresses()
            ->find($validated['address_id']);

        if (! $address) {
            throw ValidationException::withMessages([
                'address_id' => ['Alamat tujuan tidak ditemukan.'],
            ]);
        }

        if (! empty($validated['listing_id'])) {
            $listing = Listing::query()
                ->whereKey($validated['listing_id'])
                ->where('status', 'active')
                ->with(['shop', 'category', 'productDetail', 'serviceDetail', 'variants'])
                ->first();

            if (! $listing || ! $listing->shop?->isAvailable()) {
                throw ValidationException::withMessages([
                    'listing_id' => ['Produk atau toko tidak tersedia.'],
                ]);
            }

            if ((int) $listing->shop->user_id === (int) $request->user()->id) {
                throw ValidationException::withMessages([
                    'listing_id' => ['Kamu tidak dapat membeli produk dari tokomu sendiri.'],
                ]);
            }

            if ($listing->type === 'service' && (int) $validated['quantity'] !== 1) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah layanan harus satu.'],
                ]);
            }

            $variant = $listing->variants->firstWhere(
                'id',
                (int) ($validated['variant_id'] ?? 0)
            );

            if ($listing->variants->isNotEmpty() && ! $variant) {
                throw ValidationException::withMessages([
                    'variant_id' => ['Pilih varian produk terlebih dahulu.'],
                ]);
            }

            if (isset($validated['variant_id']) && ! $variant) {
                throw ValidationException::withMessages([
                    'variant_id' => ['Varian tidak sesuai dengan produk.'],
                ]);
            }

            $item = new CartItem([
                'listing_id' => $listing->id,
                'variant_id' => $variant?->id,
                'quantity' => $validated['quantity'],
            ]);

            $item->setRelation('listing', $listing);
            $item->setRelation('variant', $variant);

            $items = collect([$item]);
        } else {
            $cart = $request->user()->cart()->with([
                'items.listing.shop',
                'items.listing.category',
                'items.listing.productDetail',
                'items.listing.serviceDetail',
                'items.listing.variants',
                'items.variant',
            ])->first();

            $cartItems = $cart?->items ?? collect();

            $items = $cartItems
                ->filter(fn ($item) => $item->listing
                    && $item->listing->status === 'active'
                    && $item->listing->shop?->isAvailable())
                ->values();

            if ($items->isEmpty() || $items->count() !== $cartItems->count()) {
                throw ValidationException::withMessages([
                    'cart' => ['Keranjang kosong atau memiliki produk dari toko yang tidak tersedia.'],
                ]);
            }
        }

        $productItems = $items
            ->filter(fn ($item) => $item->listing->type === 'product'
                && $item->listing->category?->slug !== 'assets')
            ->groupBy(fn ($item) => $item->listing->shop_id);

        if ($productItems->isEmpty()) {
            return response()->json([
                'requires_shipping' => false,
                'message' => 'Pesanan hanya berisi Aset dan/atau layanan sehingga tidak memerlukan pengiriman fisik.',
                'groups' => [],
            ]);
        }

        if (empty($address->postal_code) && empty($address->city) && empty($address->province)) {
            throw ValidationException::withMessages([
                'address_id' => ['Alamat tujuan belum lengkap untuk menghitung ongkos kirim.'],
            ]);
        }

        $groups = [];

        foreach ($productItems as $shopId => $shopItems) {
            $shop = $shopItems->first()->listing->shop;

            $group = [
                'shop_id' => (int) $shopId,
                'shop_name' => $shop->name,
                'origin_postal_code' => $shop->postal_code,
                'destination_postal_code' => $address->postal_code,
                'distance_km' => null,
                'actual_weight_grams' => null,
                'billable_weight_grams' => null,
                'available' => false,
                'message' => null,
                'options' => [],
            ];

            try {
                $quote = $manualShipping->quoteForShop($shop, $address, $shopItems);
                $group['distance_km'] = $quote['distance_km'];
                $group['actual_weight_grams'] = $quote['actual_weight_grams'];
                $group['billable_weight_grams'] = $quote['billable_weight_grams'];
                $group['options'] = $quote['options'];
                $group['available'] = count($quote['options']) > 0;
                $group['message'] = 'Ongkir dihitung otomatis dari berat produk dan jarak pengiriman (kurir manual JNE, JNT, TIKI).';
            } catch (ValidationException $exception) {
                $group['message'] = collect($exception->errors())->flatten()->first()
                    ?: 'Ongkos kirim belum dapat dihitung untuk toko ini.';
            }

            $groups[] = $group;
        }

        return response()->json([
            'requires_shipping' => true,
            'groups' => $groups,
            'total_options' => collect($groups)->sum(
                fn ($group) => count($group['options'])
            ),
        ]);
    }
}
