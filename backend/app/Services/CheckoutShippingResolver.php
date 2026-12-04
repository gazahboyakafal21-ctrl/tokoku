<?php

namespace App\Services;

use App\Models\Address;
use App\Models\ShippingCarrier;
use App\Models\ShippingRate;
use App\Models\ShippingService;
use App\Models\ShippingZone;
use App\Models\ShippingZonePostcode;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CheckoutShippingResolver
{
    public function __construct(
        private readonly ShippingCalculator $calculator
    ) {}

    /**
     * Validasi pilihan tarif per toko dan hitung ulang ongkir dari database.
     *
     * Format pilihan:
     * [
     *     shop_id => shipping_rate_id,
     * ]
     */
    public function resolve(
        Collection $items,
        Address $address,
        array $selectedRateIds,
        Collection $lockedShops
    ): array {
        $productGroups = $items
            ->filter(fn ($item) => $item->listing?->type === 'product'
                && $item->listing->category?->slug !== 'assets')
            ->groupBy(fn ($item) => $item->listing->shop_id);

        if ($productGroups->isEmpty()) {
            if ($selectedRateIds !== []) {
                $this->invalid('shipping_rate_ids', 'Pesanan ini tidak memerlukan pilihan kurir.');
            }

            return [
                'shipping_total' => 0,
                'by_shop' => [],
            ];
        }

        $expectedShopIds = $productGroups->keys()
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $receivedShopIds = collect(array_keys($selectedRateIds))
            ->map(fn ($id) => is_numeric($id) ? (int) $id : -1)
            ->sort()
            ->values()
            ->all();

        if ($expectedShopIds !== $receivedShopIds) {
            $this->invalid(
                'shipping_rate_ids',
                'Pilih tepat satu layanan pengiriman untuk setiap toko yang memiliki produk fisik.'
            );
        }

        if (empty($address->postal_code)) {
            $this->invalid('address_id', 'Kode pos alamat tujuan belum tersedia.');
        }

        $destination = ShippingZonePostcode::query()
            ->with('zone')
            ->where('postal_code', trim((string) $address->postal_code))
            ->whereHas('zone', fn ($query) => $query->where('is_active', true))
            ->lockForUpdate()
            ->first();

        if (! $destination || ! $destination->zone?->is_active) {
            $this->invalid(
                'shipping_rate_ids',
                'Zona pengiriman alamat tujuan belum tersedia.'
            );
        }

        $total = 0;
        $byShop = [];

        foreach ($productGroups as $shopId => $shopItems) {
            $shopId = (int) $shopId;
            $shop = $lockedShops->get($shopId);

            if (! $shop || empty($shop->postal_code)) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Kode pos asal toko belum tersedia.'
                );
            }

            $origin = ShippingZonePostcode::query()
                ->with('zone')
                ->where('postal_code', trim((string) $shop->postal_code))
                ->whereHas('zone', fn ($query) => $query->where('is_active', true))
                ->lockForUpdate()
                ->first();

            if (! $origin || ! $origin->zone?->is_active) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Zona pengiriman asal toko belum tersedia.'
                );
            }

            $rateId = $selectedRateIds[(string) $shopId]
                ?? $selectedRateIds[$shopId]
                ?? null;

            if (! is_numeric($rateId) || (int) $rateId < 1) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Pilihan tarif pengiriman tidak valid.'
                );
            }

            // Baca service_id terlebih dahulu untuk menentukan urutan penguncian.
            $ratePreview = ShippingRate::query()->find((int) $rateId);

            if (! $ratePreview) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Tarif pengiriman yang dipilih tidak ditemukan.'
                );
            }

            $service = ShippingService::query()
                ->whereKey($ratePreview->shipping_service_id)
                ->lockForUpdate()
                ->first();

            if (! $service || ! $service->is_active) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Layanan pengiriman sudah tidak aktif.'
                );
            }

            $carrier = ShippingCarrier::query()
                ->whereKey($service->carrier_id)
                ->lockForUpdate()
                ->first();

            if (! $carrier || ! $carrier->is_active) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Kurir yang dipilih sudah tidak aktif.'
                );
            }

            $rate = ShippingRate::query()
                ->whereKey((int) $rateId)
                ->lockForUpdate()
                ->first();

            if (
                ! $rate
                || (int) $rate->shipping_service_id !== (int) $service->id
                || ! $rate->is_active
                || ! $rate->verified_at
                || $rate->verified_at->isFuture()
                || ! is_string($rate->source_url)
                || ! str_starts_with(strtolower($rate->source_url), 'https://')
                || ! $rate->effective_from
                || $rate->effective_from->gt(today())
                || ($rate->effective_until && $rate->effective_until->lt(today()))
                || (int) $rate->origin_zone_id !== (int) $origin->shipping_zone_id
                || (int) $rate->destination_zone_id !== (int) $destination->shipping_zone_id
            ) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Tarif kurir sudah berubah, kedaluwarsa, atau tidak sesuai dengan alamat.'
                );
            }

            $requiredZoneIds = array_values(array_unique([
                (int) $rate->origin_zone_id,
                (int) $rate->destination_zone_id,
            ]));

            $activeZones = ShippingZone::query()
                ->whereIn('id', $requiredZoneIds)
                ->where('is_active', true)
                ->lockForUpdate()
                ->count();

            if ($activeZones !== count($requiredZoneIds)) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Zona asal atau tujuan sudah tidak aktif.'
                );
            }

            $weight = $this->calculator->calculateBillableWeight(
                $shopItems,
                $service
            );

            // Memastikan tarif yang dipilih masih satu-satunya tarif yang cocok.
            $matchedRate = $this->calculator->findRate(
                $service,
                (int) $origin->shipping_zone_id,
                (int) $destination->shipping_zone_id,
                $weight['billable_weight_grams']
            );

            if (! $matchedRate || (int) $matchedRate->id !== (int) $rate->id) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Pilihan tarif tidak lagi cocok dengan berat dan rute pengiriman.'
                );
            }

            $fee = (int) round((float) $rate->price, 0, PHP_ROUND_HALF_UP);
            if ($fee < 1) {
                $this->invalid(
                    'shipping_rate_ids',
                    'Nominal tarif pengiriman tidak valid.'
                );
            }

            $total += $fee;

            $byShop[$shopId] = [
                'shipping_fee' => $fee,
                'shipping_details' => [
                    'carrier_id' => $carrier->id,
                    'carrier' => $carrier->name,
                    'carrier_website' => $carrier->website,
                    'service_id' => $service->id,
                    'service' => $service->name,
                    'rate_id' => $rate->id,
                    'origin_postal_code' => $shop->postal_code,
                    'destination_postal_code' => $address->postal_code,
                    'actual_weight_grams' => $weight['actual_weight_grams'],
                    'volumetric_weight_grams' => $weight['volumetric_weight_grams'],
                    'billable_weight_grams' => $weight['billable_weight_grams'],
                    'source_url' => $rate->source_url,
                    'verified_at' => $rate->verified_at->toIso8601String(),
                ],
            ];
        }

        return [
            'shipping_total' => $total,
            'by_shop' => $byShop,
        ];
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([
            $field => [$message],
        ]);
    }
}
