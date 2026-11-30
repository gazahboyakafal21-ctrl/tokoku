<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShippingCarrier;
use App\Models\ShippingService;
use App\Models\ShippingZone;
use App\Models\ShippingZonePostcode;
use App\Models\ShippingRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShippingController extends Controller
{
    public function carriers(): JsonResponse
    {
        return response()->json([
            'carriers' => ShippingCarrier::query()
                ->withCount('services')
                ->with('services')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeCarrier(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/', 'unique:shipping_carriers,code'],
            'name' => ['required', 'string', 'max:100'],
            'website' => ['nullable', 'url', 'max:2000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);

        $carrier = ShippingCarrier::query()->create([
            ...$data,
            'is_active' => false,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        return response()->json([
            'message' => 'Kurir berhasil ditambahkan dalam keadaan nonaktif.',
            'carrier' => $carrier,
        ], 201);
    }

    public function updateCarrier(Request $request, int $carrierId): JsonResponse
    {
        $carrier = DB::transaction(function () use ($request, $carrierId) {
            $carrier = ShippingCarrier::query()
                ->lockForUpdate()
                ->findOrFail($carrierId);

            $data = $request->validate([
                'name' => ['sometimes', 'required', 'string', 'max:100'],
                'website' => ['sometimes', 'nullable', 'url', 'max:2000'],
                'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
                'is_active' => ['sometimes', 'boolean'],
            ]);

            $carrier->fill($data)->save();

            return $carrier;
        });

        return response()->json([
            'message' => 'Pengaturan kurir diperbarui.',
            'carrier' => $carrier->fresh()->loadCount('services'),
        ]);
    }

    public function services(): JsonResponse
    {
        return response()->json([
            'services' => ShippingService::query()
                ->with('carrier:id,code,name,is_active')
                ->withCount('rates')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeService(Request $request): JsonResponse
    {
        $data = $request->validate([
            'carrier_id' => ['required', 'integer', 'exists:shipping_carriers,id'],
            'code' => [
                'required',
                'string',
                'max:60',
                'regex:/^[a-zA-Z0-9_-]+$/',
                Rule::unique('shipping_services', 'code')
                    ->where(fn ($query) => $query->where('carrier_id', $request->input('carrier_id'))),
            ],
            'name' => ['required', 'string', 'max:100'],
            'estimated_min_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'estimated_max_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'volumetric_divisor' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'weight_rounding_grams' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);

        if (
            isset($data['estimated_min_days'], $data['estimated_max_days']) &&
            $data['estimated_min_days'] > $data['estimated_max_days']
        ) {
            throw ValidationException::withMessages([
                'estimated_max_days' => ['Estimasi maksimal tidak boleh lebih kecil dari estimasi minimal.'],
            ]);
        }

        $service = ShippingService::query()->create([
            ...$data,
            'is_active' => false,
        ]);

        return response()->json([
            'message' => 'Layanan pengiriman berhasil ditambahkan dalam keadaan nonaktif.',
            'service' => $service->load('carrier'),
        ], 201);
    }

    public function updateService(Request $request, int $serviceId): JsonResponse
    {
        $service = DB::transaction(function () use ($request, $serviceId) {
            $service = ShippingService::query()
                ->lockForUpdate()
                ->findOrFail($serviceId);

            $data = $request->validate([
                'code' => ['sometimes', 'required', 'string', 'max:60', 'regex:/^[a-zA-Z0-9_-]+$/',
                    Rule::unique('shipping_services', 'code')
                        ->where(fn ($query) => $query->where('carrier_id', $service->carrier_id))
                        ->ignore($service->id)],
                'name' => ['sometimes', 'required', 'string', 'max:100'],
                'estimated_min_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:365'],
                'estimated_max_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:365'],
                'volumetric_divisor' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
                'weight_rounding_grams' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000000'],
                'is_active' => ['sometimes', 'boolean'],
            ]);

            $min = $data['estimated_min_days'] ?? $service->estimated_min_days;
            $max = $data['estimated_max_days'] ?? $service->estimated_max_days;

            if ($min !== null && $max !== null && $min > $max) {
                throw ValidationException::withMessages([
                    'estimated_max_days' => ['Estimasi maksimal tidak boleh lebih kecil dari estimasi minimal.'],
                ]);
            }

            if (
                ($data['is_active'] ?? false) &&
                !ShippingCarrier::query()
                    ->whereKey($service->carrier_id)
                    ->where('is_active', true)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'is_active' => ['Aktifkan kurir terlebih dahulu.'],
                ]);
            }

            $service->fill($data)->save();

            return $service;
        });

        return response()->json([
            'message' => 'Pengaturan layanan pengiriman diperbarui.',
            'service' => $service->fresh()->load('carrier'),
        ]);
    }

    public function zones(): JsonResponse
    {
        return response()->json([
            'zones' => ShippingZone::query()
                ->withCount('postcodes')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeZone(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:shipping_zones,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $zone = ShippingZone::query()->create([
            ...$data,
            'code' => strtoupper($data['code']),
            'is_active' => false,
        ]);

        return response()->json([
            'message' => 'Zona pengiriman berhasil dibuat dalam keadaan nonaktif.',
            'zone' => $zone,
        ], 201);
    }

    public function updateZone(Request $request, int $zoneId): JsonResponse
    {
        $zone = DB::transaction(function () use ($request, $zoneId) {
            $zone = ShippingZone::query()
                ->lockForUpdate()
                ->findOrFail($zoneId);

            $data = $request->validate([
                'name' => ['sometimes', 'required', 'string', 'max:120'],
                'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'is_active' => ['sometimes', 'boolean'],
            ]);

            if (
                ($data['is_active'] ?? false) &&
                !$zone->postcodes()->exists()
            ) {
                throw ValidationException::withMessages([
                    'is_active' => ['Tambahkan setidaknya satu kode pos sebelum mengaktifkan zona.'],
                ]);
            }

            $zone->fill($data)->save();

            return $zone;
        });

        return response()->json([
            'message' => 'Zona pengiriman diperbarui.',
            'zone' => $zone->fresh()->loadCount('postcodes'),
        ]);
    }

    public function addPostcode(Request $request, int $zoneId): JsonResponse
    {
        $data = $request->validate([
            'postal_code' => ['required', 'string', 'regex:/^[0-9]{5,10}$/', 'unique:shipping_zone_postcodes,postal_code'],
            'province' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
        ]);

        $postcode = DB::transaction(function () use ($zoneId, $data) {
            $zone = ShippingZone::query()
                ->lockForUpdate()
                ->findOrFail($zoneId);

            return $zone->postcodes()->create($data);
        });

        return response()->json([
            'message' => 'Kode pos berhasil ditambahkan ke zona.',
            'postcode' => $postcode,
        ], 201);
    }

    public function deletePostcode(int $zoneId, int $postcodeId): JsonResponse
    {
        DB::transaction(function () use ($zoneId, $postcodeId) {
            $postcode = ShippingZonePostcode::query()
                ->where('shipping_zone_id', $zoneId)
                ->lockForUpdate()
                ->findOrFail($postcodeId);

            $postcode->delete();
        });

        return response()->json([
            'message' => 'Pemetaan kode pos berhasil dihapus.',
        ]);
    }

    public function rates(): JsonResponse
    {
        $rates = ShippingRate::query()
            ->with([
                'service.carrier',
                'originZone',
                'destinationZone',
            ])
            ->latest('id')
            ->paginate(30);

        return response()->json($rates);
    }

    public function storeRate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'shipping_service_id' => ['required', 'integer', 'exists:shipping_services,id'],
            'origin_zone_id' => ['required', 'integer', 'different:destination_zone_id', 'exists:shipping_zones,id'],
            'destination_zone_id' => ['required', 'integer', 'exists:shipping_zones,id'],
            'min_weight_grams' => ['required', 'integer', 'min:0'],
            'max_weight_grams' => ['nullable', 'integer', 'gt:min_weight_grams'],
            'price' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'source_url' => ['nullable', 'url', 'max:2000'],
            'verified_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $rate = DB::transaction(function () use ($data) {
            $data['is_active'] = false;

            if (request()->boolean('is_active')) {
                $data['is_active'] = true;
                $this->assertRateCanBeActivated($data);
            }

            return ShippingRate::query()->create($data);
        });

        return response()->json([
            'message' => $rate->is_active
                ? 'Tarif terverifikasi berhasil dibuat dan diaktifkan.'
                : 'Tarif berhasil dibuat dalam keadaan nonaktif.',
            'rate' => $rate->load([
                'service.carrier',
                'originZone',
                'destinationZone',
            ]),
        ], 201);
    }

    public function updateRate(Request $request, int $rateId): JsonResponse
    {
        $rate = DB::transaction(function () use ($request, $rateId) {
            $rate = ShippingRate::query()
                ->lockForUpdate()
                ->findOrFail($rateId);

            $data = $request->validate([
                'min_weight_grams' => ['sometimes', 'required', 'integer', 'min:0'],
                'max_weight_grams' => ['sometimes', 'nullable', 'integer', 'min:0'],
                'price' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:1000000000'],
                'effective_from' => ['sometimes', 'required', 'date'],
                'effective_until' => ['sometimes', 'nullable', 'date'],
                'source_url' => ['sometimes', 'nullable', 'url', 'max:2000'],
                'verified_at' => ['sometimes', 'nullable', 'date'],
                'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'is_active' => ['sometimes', 'boolean'],
            ]);

            $merged = array_merge($rate->getAttributes(), $data);

            if (
                $merged['max_weight_grams'] !== null &&
                (int) $merged['max_weight_grams'] <= (int) $merged['min_weight_grams']
            ) {
                throw ValidationException::withMessages([
                    'max_weight_grams' => ['Berat maksimal harus lebih besar dari berat minimal.'],
                ]);
            }

            if (
                $merged['effective_until'] !== null &&
                strtotime((string) $merged['effective_until']) <
                    strtotime((string) $merged['effective_from'])
            ) {
                throw ValidationException::withMessages([
                    'effective_until' => ['Tanggal berakhir tidak boleh sebelum tanggal mulai.'],
                ]);
            }

            $willBeActive = (bool) ($data['is_active'] ?? $rate->is_active);

            if ($willBeActive) {
                $this->assertRateCanBeActivated($merged, $rate->id);
            }

            $rate->fill($data)->save();

            return $rate;
        }, 3);

        return response()->json([
            'message' => $rate->is_active
                ? 'Tarif berhasil diperbarui dan tetap aktif.'
                : 'Tarif berhasil diperbarui.',
            'rate' => $rate->fresh()->load([
                'service.carrier',
                'originZone',
                'destinationZone',
            ]),
        ]);
    }

    private function assertRateCanBeActivated(
        array $data,
        ?int $exceptRateId = null
    ): void {
        $service = ShippingService::query()
            ->whereKey($data['shipping_service_id'])
            ->lockForUpdate()
            ->firstOrFail();

        if (
            !$service->is_active ||
            !$service->carrier()->where('is_active', true)->exists()
        ) {
            throw ValidationException::withMessages([
                'shipping_service_id' => ['Aktifkan kurir dan layanan terlebih dahulu.'],
            ]);
        }

        foreach (['origin_zone_id', 'destination_zone_id'] as $field) {
            if (!ShippingZone::query()
                ->whereKey($data[$field])
                ->where('is_active', true)
                ->exists()) {
                throw ValidationException::withMessages([
                    $field => ['Zona pengiriman harus aktif sebelum tarif diaktifkan.'],
                ]);
            }
        }

        $sourceUrl = (string) ($data['source_url'] ?? '');
        $verifiedAt = $data['verified_at'] ?? null;

        if (
            !str_starts_with(strtolower($sourceUrl), 'https://') ||
            !$verifiedAt ||
            now()->lt(\Illuminate\Support\Carbon::parse($verifiedAt))
        ) {
            throw ValidationException::withMessages([
                'source_url' => [
                    'Tarif memerlukan sumber referensi HTTPS dan waktu verifikasi yang sudah dilakukan.',
                ],
            ]);
        }

        $query = ShippingRate::query()
            ->where('shipping_service_id', $data['shipping_service_id'])
            ->where('origin_zone_id', $data['origin_zone_id'])
            ->where('destination_zone_id', $data['destination_zone_id'])
            ->where('is_active', true);

        if ($exceptRateId !== null) {
            $query->whereKeyNot($exceptRateId);
        }

        if ($data['effective_until'] !== null) {
            $query->whereDate(
                'effective_from',
                '<=',
                $data['effective_until']
            );
        }

        $query
            ->where(function ($subquery) use ($data) {
                $subquery->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $data['effective_from']);
            })
            ->when($data['max_weight_grams'] !== null, function ($subquery) use ($data) {
                $subquery->where('min_weight_grams', '<=', $data['max_weight_grams']);
            })
            ->where(function ($subquery) use ($data) {
                $subquery->whereNull('max_weight_grams')
                    ->orWhere('max_weight_grams', '>=', $data['min_weight_grams']);
            });

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'min_weight_grams' => [
                    'Tarif bertumpang tindih dengan tarif aktif pada rute, rentang berat, dan periode yang sama.',
                ],
            ]);
        }
    }

}
