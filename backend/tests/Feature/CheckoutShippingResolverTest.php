<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\ShippingCarrier;
use App\Models\ShippingRate;
use App\Models\ShippingService;
use App\Models\ShippingZone;
use App\Models\ShippingZonePostcode;
use App\Models\User;
use App\Services\CheckoutShippingResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CheckoutShippingResolverTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(
        bool $sameZone = false,
        array $rateOverrides = []
    ): array {
        $seller = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);

        $buyer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);

        $shop = $seller->shop()->create([
            'name' => 'Toko Pengiriman Test',
            'slug' => 'toko-pengiriman-test',
            'status' => 'active',
            'postal_code' => '42111',
        ]);

        $category = Category::query()->create([
            'name' => 'Produk Pengiriman Test',
            'slug' => 'produk-pengiriman-test',
            'type' => 'product',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk Berat 1001 Gram',
            'slug' => 'produk-berat-1001-gram',
            'description' => 'Produk untuk tes ongkir.',
            'price' => 100000,
            'status' => 'active',
        ]);

        $detail = $listing->productDetail()->create([
            'condition' => 'good',
            'stock' => 10,
            'weight_grams' => 1001,
        ]);

        $listing->setRelation('productDetail', $detail);
        $listing->setRelation('category', $category);
        $listing->setRelation('shop', $shop);

        $item = new CartItem([
            'listing_id' => $listing->id,
            'quantity' => 1,
        ]);
        $item->setRelation('listing', $listing);

        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'BANTEN',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42112',
            'address_line' => 'Jl. Pengujian No. 1',
            'is_default' => true,
        ]);

        $carrier = ShippingCarrier::query()->create([
            'code' => 'test-carrier',
            'name' => 'Kurir Test',
            'is_active' => true,
        ]);

        $service = ShippingService::query()->create([
            'carrier_id' => $carrier->id,
            'code' => 'REG',
            'name' => 'Reguler',
            'weight_rounding_grams' => 500,
            'is_active' => true,
        ]);

        $originZone = ShippingZone::query()->create([
            'code' => 'TEST-ORIGIN',
            'name' => 'Zona Asal Test',
            'is_active' => true,
        ]);

        $destinationZone = $sameZone
            ? $originZone
            : ShippingZone::query()->create([
                'code' => 'TEST-DESTINATION',
                'name' => 'Zona Tujuan Test',
                'is_active' => true,
            ]);

        ShippingZonePostcode::query()->create([
            'shipping_zone_id' => $originZone->id,
            'postal_code' => '42111',
        ]);

        ShippingZonePostcode::query()->create([
            'shipping_zone_id' => $destinationZone->id,
            'postal_code' => '42112',
        ]);

        $rate = ShippingRate::query()->create(array_merge([
            'shipping_service_id' => $service->id,
            'origin_zone_id' => $originZone->id,
            'destination_zone_id' => $destinationZone->id,
            'min_weight_grams' => 1000,
            'max_weight_grams' => 2000,
            'price' => 12500,
            'effective_from' => today()->toDateString(),
            'effective_until' => null,
            'source_url' => 'https://carrier.example/tariff',
            'verified_at' => now()->subMinute(),
            'is_active' => true,
        ], $rateOverrides));

        return [
            $address,
            $shop,
            collect([$item]),
            $rate,
        ];
    }

    private function assetItem($shop): CartItem
    {
        $category = Category::query()
            ->where('slug', 'assets')
            ->firstOrFail();

        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Rumah Aset Pengujian',
            'slug' => 'rumah-aset-pengujian-ongkir',
            'description' => 'Aset untuk pengujian ongkir nol.',
            'price' => 750000000,
            'status' => 'active',
        ]);

        $listing->setRelation('category', $category);
        $listing->setRelation('shop', $shop);

        $item = new CartItem([
            'listing_id' => $listing->id,
            'quantity' => 1,
        ]);
        $item->setRelation('listing', $listing);

        return $item;
    }

    public function test_asset_only_order_does_not_require_shipping(): void
    {
        [$address, $shop] = $this->fixture();

        $result = app(CheckoutShippingResolver::class)->resolve(
            collect([$this->assetItem($shop)]),
            $address,
            [],
            collect([$shop])->keyBy('id')
        );

        $this->assertSame(0, $result['shipping_total']);
        $this->assertSame([], $result['by_shop']);
    }

    public function test_asset_is_excluded_from_shipping_in_a_mixed_cart(): void
    {
        [$address, $shop, $items, $rate] = $this->fixture();

        $items->push($this->assetItem($shop));

        $result = app(CheckoutShippingResolver::class)->resolve(
            $items,
            $address,
            [$shop->id => $rate->id],
            collect([$shop])->keyBy('id')
        );

        $this->assertSame(12500, $result['shipping_total']);
        $this->assertSame(12500, $result['by_shop'][$shop->id]['shipping_fee']);
        $this->assertSame(
            1500,
            $result['by_shop'][$shop->id]['shipping_details']['billable_weight_grams']
        );
    }

    public function test_valid_rate_is_recalculated_from_database(): void
    {
        [$address, $shop, $items, $rate] = $this->fixture();

        $shops = collect([$shop])->keyBy('id');

        $result = app(CheckoutShippingResolver::class)->resolve(
            $items,
            $address,
            [$shop->id => $rate->id],
            $shops
        );

        $this->assertSame(12500, $result['shipping_total']);
        $this->assertSame(12500, $result['by_shop'][$shop->id]['shipping_fee']);
        $this->assertSame(
            1500,
            $result['by_shop'][$shop->id]['shipping_details']['billable_weight_grams']
        );
        $this->assertSame(
            $rate->id,
            $result['by_shop'][$shop->id]['shipping_details']['rate_id']
        );
    }

    public function test_origin_and_destination_can_share_the_same_zone(): void
    {
        [$address, $shop, $items, $rate] = $this->fixture(true);

        $result = app(CheckoutShippingResolver::class)->resolve(
            $items,
            $address,
            [$shop->id => $rate->id],
            collect([$shop])->keyBy('id')
        );

        $this->assertSame(12500, $result['shipping_total']);
    }

    public function test_expired_rate_is_rejected(): void
    {
        [$address, $shop, $items, $rate] = $this->fixture(false, [
            'effective_until' => today()->subDay()->toDateString(),
        ]);

        try {
            app(CheckoutShippingResolver::class)->resolve(
                $items,
                $address,
                [$shop->id => $rate->id],
                collect([$shop])->keyBy('id')
            );

            $this->fail('Tarif kedaluwarsa seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'shipping_rate_ids',
                $exception->errors()
            );
        }
    }

    public function test_unknown_rate_id_is_rejected(): void
    {
        [$address, $shop, $items] = $this->fixture();

        try {
            app(CheckoutShippingResolver::class)->resolve(
                $items,
                $address,
                [$shop->id => 999999999],
                collect([$shop])->keyBy('id')
            );

            $this->fail('ID tarif yang tidak dikenal seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'shipping_rate_ids',
                $exception->errors()
            );
        }
    }
}
