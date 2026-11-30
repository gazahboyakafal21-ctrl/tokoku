<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Voucher;
use App\Models\VoucherClaim;
use Illuminate\Validation\ValidationException;

class CheckoutVoucherResolver
{
    /**
     * Validasi klaim milik pembeli dan hitung diskon ongkir.
     * Panggil hanya di dalam DB::transaction().
     */
    public function resolve(
        int $claimId,
        int $userId,
        int $shippingTotal
    ): array {
        if ($shippingTotal < 1) {
            $this->invalid('voucher_claim_id', 'Voucher hanya dapat digunakan jika ada ongkos kirim.');
        }

        $claimPreview = VoucherClaim::query()
            ->whereKey($claimId)
            ->where('user_id', $userId)
            ->first();

        if (!$claimPreview) {
            $this->invalid('voucher_claim_id', 'Klaim voucher tidak ditemukan.');
        }

        // Urutan lock konsisten dengan proses klaim voucher.
        $voucher = Voucher::query()
            ->whereKey($claimPreview->voucher_id)
            ->lockForUpdate()
            ->first();

        $claim = VoucherClaim::query()
            ->whereKey($claimId)
            ->where('user_id', $userId)
            ->lockForUpdate()
            ->first();

        if (!$voucher || !$claim || (int) $claim->voucher_id !== (int) $voucher->id) {
            $this->invalid('voucher_claim_id', 'Klaim voucher tidak valid.');
        }

        if ($claim->used_at || $claim->used_order_id) {
            $this->invalid('voucher_claim_id', 'Voucher sudah digunakan atau sedang terikat pada pesanan lain.');
        }

        if (
            !$voucher->is_active
            || $voucher->discount_type !== 'shipping_percent'
        ) {
            $this->invalid('voucher_claim_id', 'Voucher tidak aktif atau bukan voucher ongkos kirim.');
        }

        if ($voucher->starts_at && now()->lt($voucher->starts_at)) {
            $this->invalid('voucher_claim_id', 'Voucher belum mulai berlaku.');
        }

        if ($voucher->ends_at && now()->gt($voucher->ends_at)) {
            $this->invalid('voucher_claim_id', 'Masa berlaku voucher telah berakhir.');
        }

        if (
            $voucher->new_user_only
            && Order::query()
                ->where('user_id', $userId)
                ->where('payment_status', 'paid')
                ->exists()
        ) {
            $this->invalid('voucher_claim_id', 'Voucher ini hanya berlaku untuk pengguna yang belum pernah menyelesaikan pembayaran.');
        }

        $percentage = (float) $voucher->discount_value;
        $cap = $voucher->max_discount_amount;

        if (
            $percentage <= 0
            || $percentage > 100
            || $cap === null
            || (float) $cap <= 0
        ) {
            $this->invalid('voucher_claim_id', 'Konfigurasi batas diskon voucher belum valid.');
        }

        $percentageDiscount = (int) round(
            $shippingTotal * $percentage / 100,
            0,
            PHP_ROUND_HALF_UP
        );

        $discount = min(
            $percentageDiscount,
            (int) round((float) $cap, 0, PHP_ROUND_HALF_UP),
            $shippingTotal
        );

        if ($discount < 1) {
            $this->invalid('voucher_claim_id', 'Voucher tidak menghasilkan diskon pada ongkos kirim ini.');
        }

        return [
            'claim' => $claim,
            'code' => $voucher->code,
            'shipping_amount' => $shippingTotal,
            'discount_amount' => $discount,
        ];
    }

    public function reserve(array $reservation, Order $order): void
    {
        /** @var VoucherClaim $claim */
        $claim = $reservation['claim'];

        $claim->update([
            'used_order_id' => $order->id,
            'shipping_amount' => $reservation['shipping_amount'],
            'discount_amount' => $reservation['discount_amount'],
        ]);
    }

    public function markUsedForOrder(int $orderId): void
    {
        $claim = VoucherClaim::query()
            ->where('used_order_id', $orderId)
            ->lockForUpdate()
            ->first();

        if ($claim && !$claim->used_at) {
            $claim->update(['used_at' => now()]);
        }
    }

    public function releaseForOrder(int $orderId): void
    {
        $claim = VoucherClaim::query()
            ->where('used_order_id', $orderId)
            ->whereNull('used_at')
            ->lockForUpdate()
            ->first();

        if ($claim) {
            $claim->update([
                'used_order_id' => null,
                'shipping_amount' => null,
                'discount_amount' => 0,
            ]);
        }
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([
            $field => [$message],
        ]);
    }
}
