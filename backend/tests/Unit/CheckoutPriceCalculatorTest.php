<?php

namespace Tests\Unit;

use App\Services\CheckoutPriceCalculator;
use Tests\TestCase;

class CheckoutPriceCalculatorTest extends TestCase
{
    private function item(
        string $type,
        int $price,
        int $quantity = 1,
        float $dp = 100
    ): object {
        $listing = (object) [
            'type' => $type,
            'price' => $price,
            'serviceDetail' => (object) ['dp_percentage' => $dp],
        ];

        return (object) [
            'listing' => $listing,
            'quantity' => $quantity,
        ];
    }

    public function test_product_of_fifty_thousand_has_two_thousand_five_hundred_fee(): void
    {
        $result = app(CheckoutPriceCalculator::class)->calculate(
            collect([$this->item('product', 50000)])
        );

        $this->assertSame(50000, $result['product_subtotal']);
        $this->assertSame(2500, $result['service_fee_total']);
        $this->assertSame(52500, $result['payment_amount']);
        $this->assertSame(52500, $result['grand_total']);
    }

    public function test_mixed_product_and_service_preserves_seller_dp(): void
    {
        $result = app(CheckoutPriceCalculator::class)->calculate(
            collect([
                $this->item('product', 100000),
                $this->item('service', 200000, 1, 50),
            ]),
            15000
        );

        $this->assertSame(300000, $result['subtotal']);
        $this->assertSame(5000, $result['service_fee_total']);
        $this->assertSame(100000, $result['service_dp_amount']);
        $this->assertSame(100000, $result['remaining_service_amount']);
        $this->assertSame(220000, $result['payment_amount']);
        $this->assertSame(320000, $result['grand_total']);
    }

    public function test_service_only_order_has_no_product_service_fee(): void
    {
        $result = app(CheckoutPriceCalculator::class)->calculate(
            collect([$this->item('service', 200000, 1, 50)])
        );

        $this->assertSame(0, $result['service_fee_total']);
        $this->assertSame(100000, $result['payment_amount']);
        $this->assertSame(200000, $result['grand_total']);
    }

    public function test_tax_and_shipping_are_added_to_payment_amount(): void
    {
        $result = app(CheckoutPriceCalculator::class)->calculate(
            collect([$this->item('product', 50000)]),
            10000,
            500
        );

        $this->assertSame(10000, $result['shipping_total']);
        $this->assertSame(500, $result['tax_total']);
        $this->assertSame(63000, $result['payment_amount']);
        $this->assertSame(63000, $result['grand_total']);
    }

    public function test_shipping_voucher_discount_only_reduces_shipping(): void
    {
        $items = collect([
            (object) [
                'listing' => (object) [
                    'type' => 'product',
                    'price' => 100000,
                ],
                'quantity' => 1,
            ],
        ]);

        $result = (new \App\Services\CheckoutPriceCalculator())
            ->calculate($items, 20000, 0, 10000);

        $this->assertSame(100000, $result['product_subtotal']);
        $this->assertSame(20000, $result['shipping_total']);
        $this->assertSame(10000, $result['discount_total']);
        $this->assertSame(115000, $result['grand_total']);
        $this->assertSame(115000, $result['payment_amount']);
    }

    public function test_shipping_voucher_discount_cannot_exceed_shipping(): void
    {
        $items = collect([
            (object) [
                'listing' => (object) [
                    'type' => 'product',
                    'price' => 100000,
                ],
                'quantity' => 1,
            ],
        ]);

        $this->expectException(\InvalidArgumentException::class);

        (new \App\Services\CheckoutPriceCalculator())
            ->calculate($items, 20000, 0, 20001);
    }


    public function test_shipping_voucher_does_not_change_service_dp(): void
    {
        $items = collect([
            (object) [
                'listing' => (object) [
                    'type' => 'product',
                    'price' => 100000,
                ],
                'quantity' => 1,
            ],
            (object) [
                'listing' => (object) [
                    'type' => 'service',
                    'price' => 200000,
                    'serviceDetail' => (object) [
                        'dp_percentage' => 50,
                    ],
                ],
                'quantity' => 1,
            ],
        ]);

        $result = (new \App\Services\CheckoutPriceCalculator())
            ->calculate($items, 20000, 0, 10000);

        $this->assertSame(300000, $result['subtotal']);
        $this->assertSame(5000, $result['service_fee_total']);
        $this->assertSame(100000, $result['service_dp_amount']);
        $this->assertSame(100000, $result['remaining_service_amount']);
        $this->assertSame(315000, $result['grand_total']);
        $this->assertSame(215000, $result['payment_amount']);
    }

}
