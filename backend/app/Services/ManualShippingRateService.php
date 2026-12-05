<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Shop;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ManualShippingRateService
{
    /**
     * Daftar ekspedisi manual yang didukung: hanya JNE, JNT, dan TIKI.
     *
     * @var array<string, array{
     *     code: string,
     *     name: string,
     *     service: string,
     *     website: string,
     *     estimated_min_days: int,
     *     estimated_max_days: int,
     *     base_fee: int,
     *     per_km_fee: float
     * }>
     */
    public const COURIERS = [
        'jne' => [
            'code' => 'jne',
            'name' => 'JNE',
            'service' => 'Reguler',
            'website' => 'https://www.jne.co.id',
            'estimated_min_days' => 2,
            'estimated_max_days' => 3,
            'base_fee' => 7000,
            'per_km_fee' => 25.0,
        ],
        'jnt' => [
            'code' => 'jnt',
            'name' => 'JNT',
            'service' => 'Reguler',
            'website' => 'https://jet.co.id',
            'estimated_min_days' => 2,
            'estimated_max_days' => 3,
            'base_fee' => 6500,
            'per_km_fee' => 27.0,
        ],
        'tiki' => [
            'code' => 'tiki',
            'name' => 'TIKI',
            'service' => 'Reguler',
            'website' => 'https://www.tiki.id',
            'estimated_min_days' => 2,
            'estimated_max_days' => 4,
            'base_fee' => 7500,
            'per_km_fee' => 24.0,
        ],
    ];

    /**
     * Koordinat kota/kabupaten utama Indonesia untuk estimasi jarak antar kota.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const CITY_COORDINATES = [
        'JAKARTA PUSAT' => [-6.1862, 106.8341],
        'JAKARTA UTARA' => [-6.1214, 106.9006],
        'JAKARTA BARAT' => [-6.1674, 106.7637],
        'JAKARTA SELATAN' => [-6.2615, 106.8106],
        'JAKARTA TIMUR' => [-6.2250, 106.9004],
        'BOGOR' => [-6.5971, 106.8060],
        'DEPOK' => [-6.4025, 106.7942],
        'TANGERANG' => [-6.1783, 106.6319],
        'TANGERANG SELATAN' => [-6.2886, 106.7179],
        'BEKASI' => [-6.2383, 106.9756],
        'SERANG' => [-6.1154, 106.1540],
        'CILEGON' => [-6.0023, 106.0112],
        'BANDUNG' => [-6.9175, 107.6191],
        'CIMAHI' => [-6.8841, 107.5413],
        'CIREBON' => [-6.7320, 108.5523],
        'TASIKMALAYA' => [-7.3506, 108.2172],
        'SEMARANG' => [-6.9667, 110.4167],
        'SURAKARTA' => [-7.5755, 110.8243],
        'SOLO' => [-7.5755, 110.8243],
        'YOGYAKARTA' => [-7.7956, 110.3695],
        'SLEMAN' => [-7.7161, 110.3556],
        'BANTUL' => [-7.8879, 110.3289],
        'SURABAYA' => [-7.2575, 112.7521],
        'SIDOARJO' => [-7.4478, 112.7183],
        'MALANG' => [-7.9666, 112.6326],
        'KEDIRI' => [-7.8480, 112.0178],
        'DENPASAR' => [-8.6705, 115.2126],
        'BADUNG' => [-8.5819, 115.1771],
        'MATARAM' => [-8.5833, 116.1167],
        'KUPANG' => [-10.1772, 123.6070],
        'BANDA ACEH' => [5.5483, 95.3238],
        'MEDAN' => [3.5952, 98.6722],
        'PADANG' => [-0.9471, 100.4172],
        'PEKANBARU' => [0.5071, 101.4478],
        'BATAM' => [1.0456, 104.0305],
        'JAMBI' => [-1.6101, 103.6131],
        'PALEMBANG' => [-2.9761, 104.7754],
        'BENGKULU' => [-3.7928, 102.2608],
        'BANDAR LAMPUNG' => [-5.4292, 105.2610],
        'PANGKAL PINANG' => [-2.1316, 106.1169],
        'PONTIANAK' => [-0.0263, 109.3425],
        'PALANGKA RAYA' => [-2.2136, 113.9108],
        'BANJARMASIN' => [-3.3186, 114.5944],
        'BALIKPAPAN' => [-1.2379, 116.8529],
        'SAMARINDA' => [-0.5022, 117.1536],
        'MANADO' => [1.4748, 124.8421],
        'PALU' => [-0.9003, 119.8780],
        'MAKASSAR' => [-5.1477, 119.4327],
        'KENDARI' => [-3.9985, 122.5129],
        'GORONTALO' => [0.5435, 123.0568],
        'AMBON' => [-3.6954, 128.1814],
        'TERNATE' => [0.7893, 127.3637],
        'JAYAPURA' => [-2.5916, 140.6690],
        'SORONG' => [-0.8762, 131.2558],
    ];

    /**
     * Koordinat pusat provinsi Indonesia.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const PROVINCE_COORDINATES = [
        'ACEH' => [4.6951, 96.7494],
        'SUMATERA UTARA' => [2.1154, 99.5451],
        'SUMATERA BARAT' => [-0.7399, 100.8000],
        'RIAU' => [0.2933, 101.7068],
        'KEPULAUAN RIAU' => [0.9167, 104.4583],
        'JAMBI' => [-1.4852, 102.4381],
        'SUMATERA SELATAN' => [-3.3194, 103.9144],
        'KEPULAUAN BANGKA BELITUNG' => [-2.7411, 106.4406],
        'BENGKULU' => [-3.5778, 102.3464],
        'LAMPUNG' => [-4.5586, 105.4068],
        'DKI JAKARTA' => [-6.2088, 106.8456],
        'JAWA BARAT' => [-6.9175, 107.6191],
        'BANTEN' => [-6.1200, 106.1503],
        'JAWA TENGAH' => [-7.1510, 110.1403],
        'DI YOGYAKARTA' => [-7.7956, 110.3695],
        'DAERAH ISTIMEWA YOGYAKARTA' => [-7.7956, 110.3695],
        'JAWA TIMUR' => [-7.5361, 112.2384],
        'BALI' => [-8.4095, 115.1889],
        'NUSA TENGGARA BARAT' => [-8.6529, 117.3616],
        'NUSA TENGGARA TIMUR' => [-8.6574, 121.0794],
        'KALIMANTAN BARAT' => [-0.2788, 111.4753],
        'KALIMANTAN TENGAH' => [-1.6815, 113.3824],
        'KALIMANTAN SELATAN' => [-3.0926, 115.2838],
        'KALIMANTAN TIMUR' => [0.5387, 116.4194],
        'KALIMANTAN UTARA' => [3.0731, 116.0414],
        'SULAWESI UTARA' => [0.6247, 123.9750],
        'GORONTALO' => [0.6999, 122.4467],
        'SULAWESI TENGAH' => [-1.4300, 121.4456],
        'SULAWESI BARAT' => [-2.8442, 119.2321],
        'SULAWESI SELATAN' => [-3.6688, 119.9741],
        'SULAWESI TENGGARA' => [-4.1449, 122.1746],
        'MALUKU' => [-3.2385, 130.1453],
        'MALUKU UTARA' => [1.5709, 127.8088],
        'PAPUA BARAT' => [-1.3361, 133.1747],
        'PAPUA BARAT DAYA' => [-0.8762, 131.2558],
        'PAPUA' => [-4.2699, 138.0804],
        'PAPUA TENGAH' => [-3.3667, 135.5000],
        'PAPUA PEGUNUNGAN' => [-4.0833, 138.9500],
        'PAPUA SELATAN' => [-8.4932, 140.4018],
    ];

    /**
     * Hitung daftar pilihan ongkir JNE, JNT, dan TIKI untuk satu toko.
     *
     * @return array{
     *     distance_km: int,
     *     actual_weight_grams: int,
     *     billable_weight_grams: int,
     *     chargeable_weight_kg: int,
     *     options: array<int, array<string, mixed>>
     * }
     */
    public function quoteForShop(Shop $shop, Address $address, Collection $shopItems): array
    {
        $actualWeightGrams = $this->calculateActualWeightGrams($shopItems);
        $billableWeightGrams = (int) (ceil($actualWeightGrams / 1000) * 1000);
        $chargeableWeightKg = max(1, (int) ($billableWeightGrams / 1000));
        $distanceKm = $this->estimateDistanceKm($shop, $address);

        $options = [];
        foreach (self::COURIERS as $courier) {
            $perKgFee = (int) (round(($courier['base_fee'] + ($distanceKm * $courier['per_km_fee'])) / 500) * 500);
            $shippingFee = max(5000, $perKgFee * $chargeableWeightKg);

            $options[] = [
                'option_id' => $courier['code'],
                'carrier_code' => $courier['code'],
                'carrier' => $courier['name'],
                'carrier_website' => $courier['website'],
                'service' => $courier['service'],
                'estimated_min_days' => $courier['estimated_min_days'],
                'estimated_max_days' => $courier['estimated_max_days'],
                'distance_km' => $distanceKm,
                'actual_weight_grams' => $actualWeightGrams,
                'billable_weight_grams' => $billableWeightGrams,
                'chargeable_weight_kg' => $chargeableWeightKg,
                'shipping_fee' => $shippingFee,
                'currency' => 'IDR',
                'is_manual' => true,
            ];
        }

        return [
            'distance_km' => $distanceKm,
            'actual_weight_grams' => $actualWeightGrams,
            'billable_weight_grams' => $billableWeightGrams,
            'chargeable_weight_kg' => $chargeableWeightKg,
            'options' => $options,
        ];
    }

    /**
     * Validasi dan hitung ongkir server-side untuk checkout dengan pilihan ekspedisi manual (JNE, JNT, TIKI).
     *
     * @param  array<int|string, string>  $selectedCarriers
     * @return array{shipping_total: int, by_shop: array<int, array<string, mixed>>}
     */
    public function resolveCheckout(
        Collection $items,
        Address $address,
        array $selectedCarriers,
        Collection $lockedShops
    ): array {
        $productGroups = $items
            ->filter(fn ($item) => $item->listing?->type === 'product'
                && $item->listing->category?->slug !== 'assets')
            ->groupBy(fn ($item) => $item->listing->shop_id);

        if ($productGroups->isEmpty()) {
            if ($selectedCarriers !== []) {
                $this->invalid('shipping_carriers', 'Pesanan ini tidak memerlukan pilihan kurir.');
            }

            return [
                'shipping_total' => 0,
                'by_shop' => [],
            ];
        }

        if (empty($address->postal_code) && empty($address->city) && empty($address->province)) {
            $this->invalid('address_id', 'Alamat pengiriman belum lengkap untuk menghitung ongkos kirim.');
        }

        $expectedShopIds = $productGroups->keys()
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $receivedShopIds = collect(array_keys($selectedCarriers))
            ->map(fn ($id) => is_numeric($id) ? (int) $id : -1)
            ->sort()
            ->values()
            ->all();

        if ($expectedShopIds !== $receivedShopIds) {
            $this->invalid(
                'shipping_carriers',
                'Pilih kurir (JNE, JNT, atau TIKI) untuk setiap toko yang memiliki produk fisik.'
            );
        }

        $total = 0;
        $byShop = [];

        foreach ($productGroups as $shopId => $shopItems) {
            $shopId = (int) $shopId;
            $shop = $lockedShops->get($shopId);

            if (! $shop) {
                $this->invalid('shipping_carriers', 'Data toko tidak ditemukan.');
            }

            $rawCarrier = $selectedCarriers[(string) $shopId] ?? $selectedCarriers[$shopId] ?? null;
            $carrierCode = is_string($rawCarrier) ? strtolower(trim($rawCarrier)) : '';

            if (! isset(self::COURIERS[$carrierCode])) {
                $this->invalid(
                    'shipping_carriers',
                    'Ekspedisi tidak valid. Pilihan kurir hanya JNE, JNT, atau TIKI.'
                );
            }

            $quote = $this->quoteForShop($shop, $address, $shopItems);
            $matched = collect($quote['options'])->firstWhere('carrier_code', $carrierCode);

            if (! $matched) {
                $this->invalid('shipping_carriers', 'Pilihan kurir tidak tersedia.');
            }

            $fee = (int) $matched['shipping_fee'];
            $total += $fee;

            $byShop[$shopId] = [
                'shipping_fee' => $fee,
                'shipping_details' => [
                    'mode' => 'manual',
                    'carrier_code' => $matched['carrier_code'],
                    'carrier' => $matched['carrier'],
                    'carrier_website' => $matched['carrier_website'],
                    'service' => $matched['service'],
                    'origin_postal_code' => $shop->postal_code,
                    'destination_postal_code' => $address->postal_code,
                    'distance_km' => $matched['distance_km'],
                    'actual_weight_grams' => $matched['actual_weight_grams'],
                    'billable_weight_grams' => $matched['billable_weight_grams'],
                    'chargeable_weight_kg' => $matched['chargeable_weight_kg'],
                ],
            ];
        }

        return [
            'shipping_total' => $total,
            'by_shop' => $byShop,
        ];
    }

    public function calculateActualWeightGrams(Collection $shopItems): int
    {
        $actualWeight = 0;
        $productCount = 0;

        foreach ($shopItems as $item) {
            $listing = $item->listing;
            if (! $listing || $listing->type !== 'product' || $listing->category?->slug === 'assets') {
                continue;
            }

            $weightGrams = (int) ($listing->productDetail?->weight_grams ?? 0);
            $quantity = (int) $item->quantity;

            if ($weightGrams < 1) {
                throw ValidationException::withMessages([
                    'shipping' => [
                        'Berat produk "'.$listing->title.'" belum diisi oleh penjual.',
                    ],
                ]);
            }

            if ($quantity < 1) {
                throw ValidationException::withMessages([
                    'shipping' => ['Jumlah produk pengiriman tidak valid.'],
                ]);
            }

            $productCount++;
            $actualWeight += $weightGrams * $quantity;
        }

        if ($productCount === 0) {
            throw ValidationException::withMessages([
                'shipping' => ['Tidak ada produk fisik yang memerlukan pengiriman.'],
            ]);
        }

        return $actualWeight;
    }

    public function estimateDistanceKm(Shop $shop, Address $address): int
    {
        $originProvince = $this->normalizeRegionName($shop->province);
        $destProvince = $this->normalizeRegionName($address->province);
        $originCity = $this->normalizeCityName($shop->city);
        $destCity = $this->normalizeCityName($address->city);
        $originDistrict = $this->normalizeRegionName($shop->district);
        $destDistrict = $this->normalizeRegionName($address->district);
        $originPostal = preg_replace('/\D/', '', (string) $shop->postal_code);
        $destPostal = preg_replace('/\D/', '', (string) $address->postal_code);

        if ($originPostal !== '' && $originPostal === $destPostal) {
            return 5;
        }

        if (
            $originProvince !== '' && $originProvince === $destProvince
            && $originCity !== '' && $originCity === $destCity
        ) {
            if ($originDistrict !== '' && $originDistrict === $destDistrict) {
                return 5;
            }

            return 15;
        }

        $originCoords = $this->resolveCoordinates($originCity, $originProvince, $originPostal);
        $destCoords = $this->resolveCoordinates($destCity, $destProvince, $destPostal);

        if ($originCoords !== null && $destCoords !== null) {
            $km = $this->haversineKm(
                $originCoords[0],
                $originCoords[1],
                $destCoords[0],
                $destCoords[1]
            );

            if ($km < 1 && $originProvince !== '' && $originProvince === $destProvince) {
                return $this->sameProvincePostalDistanceKm($originPostal, $destPostal);
            }

            return (int) max(15, round($km));
        }

        if ($originProvince !== '' && $originProvince === $destProvince) {
            return $this->sameProvincePostalDistanceKm($originPostal, $destPostal);
        }

        if ($originPostal !== '' && $destPostal !== '') {
            $prefixDiff = abs((int) substr($originPostal, 0, 2) - (int) substr($destPostal, 0, 2));

            return (int) max(20, min(2000, 35 + ($prefixDiff * 25)));
        }

        return 50;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function resolveCoordinates(string $city, string $province, string $postalCode): ?array
    {
        if ($city !== '') {
            if (isset(self::CITY_COORDINATES[$city])) {
                return self::CITY_COORDINATES[$city];
            }

            foreach (self::CITY_COORDINATES as $name => $coords) {
                if (str_contains($city, $name) || str_contains($name, $city)) {
                    return $coords;
                }
            }
        }

        if ($province !== '' && isset(self::PROVINCE_COORDINATES[$province])) {
            return self::PROVINCE_COORDINATES[$province];
        }

        if (strlen($postalCode) >= 2) {
            return $this->postalPrefixCoordinates(substr($postalCode, 0, 2));
        }

        return null;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function postalPrefixCoordinates(string $prefix): ?array
    {
        $code = (int) $prefix;

        return match (true) {
            $code >= 10 && $code <= 14 => self::PROVINCE_COORDINATES['DKI JAKARTA'],
            $code >= 15 && $code <= 17 => self::CITY_COORDINATES['BEKASI'],
            $code >= 40 && $code <= 41 => self::PROVINCE_COORDINATES['JAWA BARAT'],
            $code >= 42 && $code <= 44 => self::PROVINCE_COORDINATES['BANTEN'],
            $code >= 45 && $code <= 46 => self::PROVINCE_COORDINATES['JAWA BARAT'],
            $code >= 50 && $code <= 54 => self::PROVINCE_COORDINATES['JAWA TENGAH'],
            $code === 55 => self::PROVINCE_COORDINATES['DI YOGYAKARTA'],
            $code >= 56 && $code <= 59 => self::PROVINCE_COORDINATES['JAWA TENGAH'],
            $code >= 60 && $code <= 69 => self::PROVINCE_COORDINATES['JAWA TIMUR'],
            $code >= 20 && $code <= 29 => self::PROVINCE_COORDINATES['SUMATERA UTARA'],
            $code >= 30 && $code <= 39 => self::PROVINCE_COORDINATES['SUMATERA SELATAN'],
            $code >= 70 && $code <= 79 => self::PROVINCE_COORDINATES['KALIMANTAN TIMUR'],
            $code >= 80 && $code <= 82 => self::PROVINCE_COORDINATES['BALI'],
            $code >= 83 && $code <= 87 => self::PROVINCE_COORDINATES['NUSA TENGGARA BARAT'],
            $code >= 90 && $code <= 95 => self::PROVINCE_COORDINATES['SULAWESI SELATAN'],
            $code >= 96 && $code <= 99 => self::PROVINCE_COORDINATES['PAPUA'],
            default => null,
        };
    }

    private function sameProvincePostalDistanceKm(string $originPostal, string $destPostal): int
    {
        if (strlen($originPostal) >= 3 && strlen($destPostal) >= 3) {
            $diff = abs((int) substr($originPostal, 0, 3) - (int) substr($destPostal, 0, 3));

            return (int) max(25, min(150, 35 + ($diff * 2)));
        }

        return 45;
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLon / 2) ** 2);

        return 2 * $earthRadiusKm * asin(min(1.0, sqrt($a)));
    }

    private function normalizeRegionName(?string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', strtoupper((string) $value)) ?? '');
    }

    private function normalizeCityName(?string $value): string
    {
        $normalized = $this->normalizeRegionName($value);

        return trim(preg_replace('/^(?:KOTA|KAB\.?|KABUPATEN)\s+/', '', $normalized) ?? '');
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([
            $field => [$message],
        ]);
    }
}
