<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SellerVoucherController extends Controller
{
    private const SELLER_CATEGORIES = ['product', 'service', 'shipping', 'all'];

    public function index(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;
        if (! $shop) {
            return response()->json(['vouchers' => []]);
        }

        $vouchers = Voucher::query()
            ->where('shop_id', $shop->id)
            ->withCount('claims')
            ->latest()
            ->get();

        return response()->json([
            'vouchers' => $vouchers,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;
        if (! $shop) {
            throw ValidationException::withMessages([
                'shop' => ['Toko tidak ditemukan.'],
            ]);
        }

        $data = $request->validate([
            'code' => [
                'required', 'string', 'max:40',
                'regex:/^[A-Za-z0-9_-]+$/',
                'unique:vouchers,code',
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['required', 'string', Rule::in(self::SELLER_CATEGORIES)],
            'discount_mode' => ['required', 'string', Rule::in(Voucher::DISCOUNT_MODES)],
            'discount_value' => ['required', 'numeric', 'min:1'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:1'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_claims' => ['required', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($data['discount_mode'] === 'percent' && (float) $data['discount_value'] > 100) {
            throw ValidationException::withMessages([
                'discount_value' => ['Potongan persentase maksimal 100%.'],
            ]);
        }

        if ($data['discount_mode'] === 'percent' && empty($data['max_discount_amount'])) {
            throw ValidationException::withMessages([
                'max_discount_amount' => ['Tentukan batas maksimal potongan untuk voucher persentase.'],
            ]);
        }

        $voucher = Voucher::query()->create([
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'category' => $data['category'],
            'discount_type' => $data['category'].'_'.$data['discount_mode'],
            'discount_value' => $data['discount_value'],
            'max_discount_amount' => $data['max_discount_amount'] ?? null,
            'min_order_amount' => $data['min_order_amount'] ?? 0,
            'max_claims' => $data['max_claims'],
            'new_user_only' => false,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'],
            'is_active' => $request->boolean('is_active', true),
            'created_by' => $request->user()->id,
            'shop_id' => $shop->id,
        ]);

        return response()->json([
            'message' => 'Voucher toko berhasil dibuat.',
            'voucher' => $voucher->loadCount('claims'),
        ], 201);
    }

    public function update(Request $request, int $voucherId): JsonResponse
    {
        $shop = $request->user()->shop;
        $voucher = Voucher::query()
            ->where('shop_id', $shop?->id)
            ->findOrFail($voucherId);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'max_claims' => ['sometimes', 'integer', 'min:1'],
            'min_order_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'ends_at' => ['sometimes', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $voucher->fill($data)->save();

        return response()->json([
            'message' => 'Voucher toko berhasil diperbarui.',
            'voucher' => $voucher->fresh()->loadCount('claims'),
        ]);
    }
}
