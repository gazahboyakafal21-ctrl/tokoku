<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Voucher;
use App\Models\VoucherClaim;
use Illuminate\Validation\ValidationException;

class CheckoutVoucherResolver
{
    /**
     * Validasi klaim milik pembeli dan hitung diskon voucher (ongkir, produk, layanan, biaya layanan, atau total).
     * Panggil hanya di dalam DB::transaction().
     *
     * @param  array<string, mixed>  $context
     */
    public function resolve(
        int $claimId,
        int $userId,
        int $shippingTotal,
        array $context = []
    ): array {
        $hasOrderContext = $context !== [];

        if (! $hasOrderContext && $shippingTotal < 1) {
            $this->invalid('voucher_claim_id', 'Voucher hanya dapat digunakan jika ada ongkos kirim.');
        }

        $claimPreview = VoucherClaim::query()
            ->whereKey($claimId)
            ->where('user_id', $userId)
            ->first();

        if (! $claimPreview) {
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

        if (! $voucher || ! $claim || (int) $claim->voucher_id !== (int) $voucher->id) {
            $this->invalid('voucher_claim_id', 'Klaim voucher tidak valid.');
        }

        if ($claim->used_at || $claim->used_order_id) {
            $this->invalid('voucher_claim_id', 'Voucher sudah digunakan atau sedang terikat pada pesanan lain.');
        }

        if (! $voucher->is_active) {
            $this->invalid('voucher_claim_id', 'Voucher tidak aktif.');
        }

        $category = $voucher->resolvedCategory();
        $mode = $voucher->resolvedMode();

        if (! $hasOrderContext && $category !== 'shipping') {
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

        $eligibleBase = $shippingTotal;
        $orderPreDiscountPayment = null;

        if ($hasOrderContext) {
            $items = collect($context['items'] ?? []);
            $shippingByShop = $context['shipping_by_shop'] ?? [];
            $checkoutType = $context['checkout_type'] ?? null;

            $scopedItems = $voucher->shop_id !== null
                ? $items->filter(fn ($item) => (int) ($item->listing?->shop_id) === (int) $voucher->shop_id)->values()
                : $items;

            if ($voucher->shop_id !== null && $scopedItems->isEmpty()) {
                $shopName = $voucher->shop?->name ?? 'toko terkait';
                $this->invalid('voucher_claim_id', 'Voucher dari '.$shopName.' hanya berlaku untuk item dari toko tersebut.');
            }

            $totals = $this->summarizeItems($items, $shippingTotal, $checkoutType);
            $scopedTotals = $voucher->shop_id !== null
                ? $this->summarizeItems(
                    $scopedItems,
                    (int) ($shippingByShop[(int) $voucher->shop_id]['shipping_fee'] ?? 0),
                    $checkoutType
                )
                : $totals;

            $minOrder = (float) ($voucher->min_order_amount ?? 0);
            if ($minOrder > 0 && $scopedTotals['items_subtotal'] < $minOrder) {
                $formatted = 'Rp'.number_format((int) round($minOrder), 0, ',', '.');
                $this->invalid('voucher_claim_id', 'Minimal belanja untuk voucher ini adalah '.$formatted.'.');
            }

            $eligibleBase = match ($category) {
                'shipping' => $scopedTotals['shipping_total'],
                'product' => $scopedTotals['product_subtotal'],
                'service' => $scopedTotals['service_dp_total'],
                'service_fee' => $scopedTotals['service_fee_total'],
                'all' => $scopedTotals['payment_base'],
                default => 0,
            };

            if ($eligibleBase < 1) {
                $reason = match ($category) {
                    'shipping' => 'Voucher hanya dapat digunakan jika ada ongkos kirim.',
                    'product' => 'Voucher potongan harga produk hanya berlaku untuk pembelian produk.',
                    'service' => 'Voucher potongan layanan hanya berlaku untuk pemesanan layanan.',
                    'service_fee' => 'Voucher potongan biaya layanan hanya berlaku jika terdapat biaya layanan.',
                    default => 'Voucher ini tidak berlaku untuk rincian pesananmu saat ini.',
                };
                $this->invalid('voucher_claim_id', $reason);
            }

            $orderPreDiscountPayment = $totals['payment_base'];
        }

        if ($mode === 'fixed') {
            $fixedAmount = (int) round((float) $voucher->discount_value, 0, PHP_ROUND_HALF_UP);
            if ($fixedAmount <= 0) {
                $this->invalid('voucher_claim_id', 'Konfigurasi nilai potongan voucher belum valid.');
            }

            $cap = $voucher->max_discount_amount !== null && (float) $voucher->max_discount_amount > 0
                ? (int) round((float) $voucher->max_discount_amount, 0, PHP_ROUND_HALF_UP)
                : $fixedAmount;

            $discount = min($fixedAmount, $cap, $eligibleBase);
        } else {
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
                $eligibleBase * $percentage / 100,
                0,
                PHP_ROUND_HALF_UP
            );

            $discount = min(
                $percentageDiscount,
                (int) round((float) $cap, 0, PHP_ROUND_HALF_UP),
                $eligibleBase
            );
        }

        if ($orderPreDiscountPayment !== null && $orderPreDiscountPayment > 1) {
            $discount = min($discount, $orderPreDiscountPayment - 1);
        }

        if ($discount < 1) {
            $this->invalid('voucher_claim_id', 'Voucher tidak menghasilkan diskon pada pesanan ini.');
        }

        return [
            'claim' => $claim,
            'code' => $voucher->code,
            'category' => $category,
            'shop_id' => $voucher->shop_id,
            'shipping_amount' => $shippingTotal,
            'discount_amount' => $discount,
        ];
    }

    /**
     * @return array{
     *     product_subtotal: int,
     *     service_subtotal: int,
     *     items_subtotal: int,
     *     service_dp_total: int,
     *     service_fee_total: int,
     *     shipping_total: int,
     *     payment_base: int
     * }
     */
    private function summarizeItems($items, int $shippingTotal, ?string $checkoutType): array
    {
        $productSubtotal = 0;
        $serviceSubtotal = 0;
        $serviceDpTotal = 0;

        foreach ($items as $item) {
            $listing = $item->listing ?? null;
            $quantity = (int) ($item->quantity ?? 0);
            if (! $listing || $quantity < 1) {
                continue;
            }

            $lineSubtotal = (int) round((float) $listing->price * $quantity, 0, PHP_ROUND_HALF_UP);

            if ($listing->type === 'product') {
                $productSubtotal += $lineSubtotal;
            } elseif ($listing->type === 'service') {
                $serviceSubtotal += $lineSubtotal;
                $dpPercentage = (float) ($listing->serviceDetail?->dp_percentage ?? 100);
                $serviceDpTotal += (int) round($lineSubtotal * $dpPercentage / 100, 0, PHP_ROUND_HALF_UP);
            }
        }

        $serviceFeeTotal = $checkoutType === 'property_booking_fee'
            ? 0
            : (int) round($productSubtotal * CheckoutPriceCalculator::SERVICE_FEE_RATE / 100, 0, PHP_ROUND_HALF_UP);

        return [
            'product_subtotal' => $productSubtotal,
            'service_subtotal' => $serviceSubtotal,
            'items_subtotal' => $productSubtotal + $serviceSubtotal,
            'service_dp_total' => $serviceDpTotal,
            'service_fee_total' => $serviceFeeTotal,
            'shipping_total' => $shippingTotal,
            'payment_base' => $productSubtotal + $serviceDpTotal + $serviceFeeTotal + $shippingTotal,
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

        if ($claim && ! $claim->used_at) {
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
