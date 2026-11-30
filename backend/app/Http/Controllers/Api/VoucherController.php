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
    public function index(Request $request): JsonResponse
    {
        $claims = VoucherClaim::query()
            ->where('user_id', $request->user()->id)
            ->with('voucher')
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

            if (!$voucher || !$voucher->is_active) {
                throw ValidationException::withMessages([
                    'code' => ['Kode voucher tidak ditemukan atau tidak aktif.'],
                ]);
            }

            if ($voucher->discount_type !== 'shipping_percent') {
                throw ValidationException::withMessages([
                    'code' => ['Voucher ini bukan voucher ongkos kirim.'],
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
            'claim' => $claim->load('voucher'),
        ], 201);
    }
}
