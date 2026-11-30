<?php

namespace Tests\Unit;

use App\Models\ShippingService;
use App\Services\ShippingCalculator;
use Tests\TestCase;

class ShippingCalculatorTest extends TestCase
{
    private function makeItem(
        int $weight,
        float $length,
        float $width,
        float $height,
        int $quantity = 1
    ): object {
        $detail = (object) [
            'weight_grams' => $weight,
            'package_length_cm' => $length,
            'package_width_cm' => $width,
            'package_height_cm' => $height,
        ];

        $listing = (object) [
            'type' => 'product',
            'title' => 'Produk Uji',
            'productDetail' => $detail,
        ];

        return (object) [
            'listing' => $listing,
            'quantity' => $quantity,
        ];
    }

    public function test_volumetric_weight_is_used_when_higher(): void
    {
        $service = new ShippingService([
            'volumetric_divisor' => 6000,
            'weight_rounding_grams' => 500,
        ]);

        $result = app(ShippingCalculator::class)->calculateBillableWeight(
            collect([$this->makeItem(500, 30, 20, 10)]),
            $service
        );

        $this->assertSame(500, $result['actual_weight_grams']);
        $this->assertSame(1000, $result['volumetric_weight_grams']);
        $this->assertSame(1000, $result['billable_weight_grams']);
    }

    public function test_actual_weight_is_rounded_up(): void
    {
        $service = new ShippingService([
            'volumetric_divisor' => 6000,
            'weight_rounding_grams' => 500,
        ]);

        $result = app(ShippingCalculator::class)->calculateBillableWeight(
            collect([$this->makeItem(1001, 10, 10, 10)]),
            $service
        );

        $this->assertSame(1001, $result['actual_weight_grams']);
        $this->assertSame(1500, $result['billable_weight_grams']);
    }
}
