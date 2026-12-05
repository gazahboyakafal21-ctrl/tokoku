<?php

namespace App\Services;

use Illuminate\Support\Collection;
use InvalidArgumentException;

class CheckoutPriceCalculator
{
    public const SERVICE_FEE_RATE = 5.0;

    public function calculate(
        Collection $items,
        int $shippingTotal = 0,
        int $taxTotal = 0,
        int $discountTotal = 0,
        bool $allowOrderDiscount = false
    ): array {
        if (
            $shippingTotal < 0
            || $taxTotal < 0
            || $discountTotal < 0
            || (! $allowOrderDiscount && $discountTotal > $shippingTotal)
        ) {
            throw new InvalidArgumentException(
                'Ongkir dan pajak tidak boleh negatif, dan diskon tidak boleh melebihi ongkir.'
            );
        }

        $productSubtotal = 0;
        $serviceSubtotal = 0;
        $servicePayment = 0;

        foreach ($items as $item) {
            $listing = $item->listing ?? null;
            $quantity = (int) ($item->quantity ?? 0);

            if (! $listing || $quantity < 1) {
                throw new InvalidArgumentException('Item checkout tidak valid.');
            }

            $lineSubtotal = (int) round(
                (float) $listing->price * $quantity,
                0,
                PHP_ROUND_HALF_UP
            );

            if ($listing->type === 'product') {
                $productSubtotal += $lineSubtotal;

                continue;
            }

            if ($listing->type === 'service') {
                $serviceSubtotal += $lineSubtotal;

                $dpPercentage = (float) ($listing->serviceDetail?->dp_percentage ?? 0);

                if ($dpPercentage < 30 || $dpPercentage > 70) {
                    throw new InvalidArgumentException(
                        'Persentase DP layanan harus antara 30% dan 70%.'
                    );
                }

                $servicePayment += (int) round(
                    $lineSubtotal * $dpPercentage / 100,
                    0,
                    PHP_ROUND_HALF_UP
                );

                continue;
            }

            throw new InvalidArgumentException(
                'Jenis listing tidak dikenali.'
            );
        }

        $subtotal = $productSubtotal + $serviceSubtotal;

        $serviceFee = (int) round(
            $productSubtotal * self::SERVICE_FEE_RATE / 100,
            0,
            PHP_ROUND_HALF_UP
        );

        $grandTotal = $subtotal
            + $serviceFee
            + $taxTotal
            + $shippingTotal
            - $discountTotal;

        $paymentAmount = $productSubtotal
            + $servicePayment
            + $serviceFee
            + $taxTotal
            + $shippingTotal
            - $discountTotal;

        return [
            'product_subtotal' => $productSubtotal,
            'service_subtotal' => $serviceSubtotal,
            'subtotal' => $subtotal,
            'service_fee_rate' => self::SERVICE_FEE_RATE,
            'service_fee_total' => $serviceFee,
            'tax_total' => $taxTotal,
            'shipping_total' => $shippingTotal,
            'discount_total' => $discountTotal,
            'grand_total' => $grandTotal,
            'service_dp_amount' => $servicePayment,
            'remaining_service_amount' => $serviceSubtotal - $servicePayment,
            'payment_amount' => $paymentAmount,
        ];
    }
}
