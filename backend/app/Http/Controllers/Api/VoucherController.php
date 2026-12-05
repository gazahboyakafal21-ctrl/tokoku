<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Voucher;
use App\Models\VoucherClaim;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoucherController extends Controller
{
    public function available(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $now = now();

        $userClaims = VoucherClaim::query()
            ->where('user_id', $userId)
            ->get()
            ->keyBy('voucher_id');

        $hasPaidOrder = Order::query()
            ->where('user_id', $userId)
            ->where('payment_status', 'paid')
            ->exists();

        $vouchers = Voucher::query()
            ->where('is_active', true)
            ->where(function ($query) use ($now) {
                $query->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now) {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', $now);
            })
            ->with('shop:id,name,slug')
            ->withCount('claims')
            ->latest('id')
            ->get()
            ->filter(function (Voucher $voucher) use ($userClaims) {
                if ($userClaims->has($voucher->id)) {
                    return true;
                }

                return $voucher->max_claims === null
                    || $voucher->claims_count < $voucher->max_claims;
            })
            ->values()
            ->map(function (Voucher $voucher) use ($userClaims, $hasPaidOrder) {
                $claim = $userClaims->get($voucher->id);

                return [
                    'id' => $voucher->id,
                    'code' => $voucher->code,
                    'name' => $voucher->name,
                    'description' => $voucher->description,
                    'category' => $voucher->resolvedCategory(),
                    'category_label' => $voucher->resolvedCategoryLabel(),
                    'discount_type' => $voucher->discount_type,
                    'discount_mode' => $voucher->resolvedMode(),
                    'discount_value' => (float) $voucher->discount_value,
                    'max_discount_amount' => $voucher->max_discount_amount !== null
                        ? (float) $voucher->max_discount_amount
                        : null,
                    'min_order_amount' => (float) ($voucher->min_order_amount ?? 0),
                    'max_claims' => $voucher->max_claims,
                    'claims_count' => $voucher->claims_count,
                    'new_user_only' => (bool) $voucher->new_user_only,
                    'new_user_blocked' => (bool) ($voucher->new_user_only && $hasPaidOrder),
                    'starts_at' => $voucher->starts_at?->toISOString(),
                    'ends_at' => $voucher->ends_at?->toISOString(),
                    'shop_id' => $voucher->shop_id,
                    'shop' => $voucher->shop,
                    'source_type' => $voucher->shop_id ? 'shop' : 'admin',
                    'source_name' => $voucher->shop?->name ?? 'Admin SiToko',
                    'already_claimed' => $claim !== null,
                    'claim' => $claim,
                ];
            });

        return response()->json([
            'vouchers' => $vouchers,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $claims = VoucherClaim::query()
            ->where('user_id', $request->user()->id)
            ->with(['voucher.shop:id,name,slug'])
            ->latest('id')
            ->get();

        return response()->json([
            'vouchers' => $claims,
        ]);
    }

    public function claim(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40'],
        ]);

        $code = strtoupper(trim($validated['code']));

        $claim = DB::transaction(function () use ($request, $code) {
            $voucher = Voucher::query()
                ->where('code', $code)
                ->lockForUpdate()
                ->first();

            if (! $voucher || ! $voucher->is_active) {
                throw ValidationException::withMessages([
                    'code' => ['Kode voucher tidak ditemukan atau tidak aktif.'],
                ]);
            }

            if ($voucher->starts_at && now()->lt($voucher->starts_at)) {
                throw ValidationException::withMessages([
                    'code' => ['Voucher belum mulai berlaku.'],
                ]);
            }

            if ($voucher->ends_at && now()->gt($voucher->ends_at)) {
                throw ValidationException::withMessages([
                    'code' => ['Masa berlaku voucher sudah berakhir.'],
                ]);
            }

            $userId = $request->user()->id;

            if (VoucherClaim::query()
                ->where('voucher_id', $voucher->id)
                ->where('user_id', $userId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'code' => ['Kamu sudah pernah mengklaim voucher ini.'],
                ]);
            }

            if (
                $voucher->new_user_only &&
                Order::query()
                    ->where('user_id', $userId)
                    ->where('payment_status', 'paid')
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'code' => ['Voucher ini hanya tersedia untuk pengguna baru yang belum pernah menyelesaikan pembayaran.'],
                ]);
            }

            if (
                $voucher->max_claims !== null &&
                VoucherClaim::query()
                    ->where('voucher_id', $voucher->id)
                    ->count() >= $voucher->max_claims
            ) {
                throw ValidationException::withMessages([
                    'code' => ['Kuota klaim voucher sudah habis.'],
                ]);
            }

            return VoucherClaim::query()->create([
                'voucher_id' => $voucher->id,
                'user_id' => $userId,
                'claimed_at' => now(),
                'discount_amount' => 0,
            ]);
        }, 3);

        return response()->json([
            'message' => 'Voucher berhasil diklaim.',
            'claim' => $claim->load('voucher.shop:id,name,slug'),
        ], 201);
    }
}
