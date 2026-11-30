<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Listing;
use App\Models\ShippingService;
use App\Models\ShippingZonePostcode;
use App\Services\ShippingCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ShippingQuoteController extends Controller
{
    public function quote(
        Request $request,
        ShippingCalculator $calculator
    ): JsonResponse {
        $validated = $request->validate([
            'address_id' => ['required', 'integer'],
            'listing_id' => ['nullable', 'integer'],
            'variant_id' => ['nullable', 'integer', 'exists:listing_variants,id'],
            'quantity' => ['required_with:listing_id', 'integer', 'min:1', 'max:100'],
        ]);

        $address = $request->user()->addresses()
            ->find($validated['address_id']);

        if (!$address) {
            throw ValidationException::withMessages([
                'address_id' => ['Alamat tujuan tidak ditemukan.'],
            ]);
        }

        if (!empty($validated['listing_id'])) {
            $listing = Listing::query()
                ->whereKey($validated['listing_id'])
                ->where('status', 'active')
                ->with(['shop', 'category', 'productDetail', 'serviceDetail', 'variants'])
                ->first();

            if (!$listing || !$listing->shop?->isAvailable()) {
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

            if ($listing->variants->isNotEmpty() && !$variant) {
                throw ValidationException::withMessages([
                    'variant_id' => ['Pilih varian produk terlebih dahulu.'],
                ]);
            }

            if (isset($validated['variant_id']) && !$variant) {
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

        if (empty($address->postal_code)) {
            throw ValidationException::withMessages([
                'address_id' => ['Kode pos alamat tujuan belum tersedia untuk pengiriman produk fisik.'],
            ]);
        }

        $destination = ShippingZonePostcode::query()
            ->with('zone')
            ->where('postal_code', trim($address->postal_code))
            ->whereHas('zone', fn ($query) => $query->where('is_active', true))
            ->first();

        $services = ShippingService::query()
            ->with('carrier')
            ->where('is_active', true)
            ->whereHas('carrier', fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->get();

        $groups = [];

        foreach ($productItems as $shopId => $shopItems) {
            $shop = $shopItems->first()->listing->shop;

            $group = [
                'shop_id' => (int) $shopId,
                'shop_name' => $shop->name,
                'origin_postal_code' => $shop->postal_code,
                'destination_postal_code' => $address->postal_code,
                'available' => false,
                'message' => null,
                'options' => [],
            ];

            if (empty($shop->postal_code)) {
                $group['message'] = 'Kode pos asal toko belum diatur oleh penjual.';
                $groups[] = $group;
                continue;
            }

            $origin = ShippingZonePostcode::query()
                ->with('zone')
                ->where('postal_code', trim($shop->postal_code))
                ->whereHas('zone', fn ($query) => $query->where('is_active', true))
                ->first();

            if (!$origin || !$destination) {
                $group['message'] = 'Zona asal atau tujuan belum tersedia di sistem SiTOKO.';
                $groups[] = $group;
                continue;
            }

            foreach ($services as $service) {
                try {
                    $weight = $calculator->calculateBillableWeight(
                        $shopItems,
                        $service
                    );
                } catch (ValidationException $exception) {
                    continue;
                }

                $rate = $calculator->findRate(
                    $service,
                    $origin->shipping_zone_id,
                    $destination->shipping_zone_id,
                    $weight['billable_weight_grams']
                );

                if (!$rate) {
                    continue;
                }

                $group['options'][] = [
                    'rate_id' => $rate->id,
                    'service_id' => $service->id,
                    'carrier' => $service->carrier->name,
                    'service' => $service->name,
                    'estimated_min_days' => $service->estimated_min_days,
                    'estimated_max_days' => $service->estimated_max_days,
                    'billable_weight_grams' => $weight['billable_weight_grams'],
                    'actual_weight_grams' => $weight['actual_weight_grams'],
                    'volumetric_weight_grams' => $weight['volumetric_weight_grams'],
                    'shipping_fee' => (int) round((float) $rate->price),
                    'currency' => 'IDR',
                    'rate_verified_at' => $rate->verified_at?->toIso8601String(),
                ];
            }

            usort(
                $group['options'],
                fn ($a, $b) => $a['shipping_fee'] <=> $b['shipping_fee']
            );

            $group['available'] = count($group['options']) > 0;
            $group['message'] = $group['available']
                ? 'Pilihan ongkir berdasarkan tarif terverifikasi.'
                : 'Belum tersedia tarif aktif dan terverifikasi untuk rute ini.';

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
