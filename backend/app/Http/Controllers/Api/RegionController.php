<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class RegionController extends Controller
{
    private const BASE_URL = 'https://www.emsifa.com/api-wilayah-indonesia/api';

    public function provinces(): JsonResponse
    {
        return $this->fetch('provinces');
    }

    public function regencies(string $provinceId): JsonResponse
    {
        return $this->fetch('regencies', $provinceId);
    }

    public function districts(string $regencyId): JsonResponse
    {
        return $this->fetch('districts', $regencyId);
    }

    public function villages(string $districtId): JsonResponse
    {
        return $this->fetch('villages', $districtId);
    }

    private function fetch(string $type, ?string $parentId = null): JsonResponse
    {
        if ($parentId !== null && (! ctype_digit($parentId) || strlen($parentId) > 10)) {
            return response()->json(['message' => 'ID wilayah tidak valid.'], 422);
        }

        $path = $parentId === null
            ? "{$type}.json"
            : "{$type}/{$parentId}.json";
        $cacheKey = 'tokoku:regions:'.$path;

        $regions = Cache::remember($cacheKey, now()->addDays(30), function () use ($path) {
            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->get(self::BASE_URL.'/'.$path);

            if (! $response->successful() || ! is_array($response->json())) {
                return null;
            }

            return collect($response->json())
                ->filter(fn ($item) => is_array($item) && isset($item['id'], $item['name']))
                ->map(fn ($item) => [
                    'id' => (string) $item['id'],
                    'name' => trim((string) $item['name']),
                ])
                ->values()
                ->all();
        });

        if (! is_array($regions)) {
            return response()->json([
                'message' => 'Data wilayah belum dapat dimuat. Silakan coba kembali.',
            ], 503);
        }

        return response()->json(['regions' => $regions]);
    }
}
