<?php

namespace App\Services;

use App\Models\ShippingRate;
use App\Models\ShippingService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use LogicException;

class ShippingCalculator
{
    /**
     * Hitung berat aktual, volumetrik, dan berat yang ditagihkan
     * untuk produk dalam satu pesanan toko.
     */
    public function calculateBillableWeight(
        Collection $items,
        ShippingService $service
    ): array {
        $actualWeight = 0;
        $volumetricWeight = 0;
        $usesVolumetric = $service->volumetric_divisor !== null;
        $productCount = 0;

        foreach ($items as $item) {
            $listing = $item->listing;

            if (!$listing || $listing->type !== 'product') {
                continue;
            }

            $detail = $listing->productDetail;
            $quantity = (int) $item->quantity;

            if (!$detail || !$detail->weight_grams || $detail->weight_grams < 1) {
                throw ValidationException::withMessages([
                    'shipping' => [
                        'Berat produk "'.$listing->title.'" belum diisi oleh penjual.',
                    ],
                ]);
            }

            if ($quantity < 1) {
                throw new LogicException('Jumlah produk pengiriman tidak valid.');
            }

            $productCount++;
            $actualWeight += (int) $detail->weight_grams * $quantity;

            if ($usesVolumetric) {
                $length = $detail->package_length_cm;
                $width = $detail->package_width_cm;
                $height = $detail->package_height_cm;

                if (
                    !$length || !$width || !$height ||
                    $length <= 0 || $width <= 0 || $height <= 0
                ) {
                    throw ValidationException::withMessages([
                        'shipping' => [
                            'Dimensi paket produk "'.$listing->title.'" belum lengkap.',
                        ],
                    ]);
                }

                $volumetricWeight += (
                    (float) $length *
                    (float) $width *
                    (float) $height /
                    (int) $service->volumetric_divisor
                ) * 1000 * $quantity;
            }
        }

        if ($productCount === 0) {
            throw new LogicException('Tidak ada produk fisik untuk dihitung ongkirnya.');
        }

        $chargeableWeight = (int) ceil(max(
            $actualWeight,
            $usesVolumetric ? $volumetricWeight : 0
        ));

        $rounding = max(1, (int) $service->weight_rounding_grams);

        $billableWeight = (int) (
            ceil($chargeableWeight / $rounding) * $rounding
        );

        return [
            'actual_weight_grams' => $actualWeight,
            'volumetric_weight_grams' => $usesVolumetric
                ? (int) ceil($volumetricWeight)
                : null,
            'chargeable_weight_grams' => $chargeableWeight,
            'billable_weight_grams' => $billableWeight,
        ];
    }

    /**
     * Cari tepat satu tarif yang aktif untuk rute dan berat tertentu.
     * Tarif yang bertumpang tindih dianggap kesalahan konfigurasi.
     */
    public function findRate(
        ShippingService $service,
        int $originZoneId,
        int $destinationZoneId,
        int $billableWeightGrams
    ): ?ShippingRate {
        $today = today()->toDateString();

        $rates = ShippingRate::query()
            ->where('shipping_service_id', $service->id)
            ->where('origin_zone_id', $originZoneId)
            ->where('destination_zone_id', $destinationZoneId)
            ->where('is_active', true)
            ->whereNotNull('verified_at')
            ->where('verified_at', '<=', now())
            ->where('source_url', 'like', 'https://%')
            ->whereDate('effective_from', '<=', $today)
            ->where(function ($query) use ($today) {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $today);
            })
            ->where('min_weight_grams', '<=', $billableWeightGrams)
            ->where(function ($query) use ($billableWeightGrams) {
                $query->whereNull('max_weight_grams')
                    ->orWhere('max_weight_grams', '>=', $billableWeightGrams);
            })
            ->limit(2)
            ->get();

        if ($rates->count() > 1) {
            throw new LogicException(
                'Ada tarif pengiriman yang bertumpang tindih. Periksa konfigurasi admin.'
            );
        }

        return $rates->first();
    }
}
