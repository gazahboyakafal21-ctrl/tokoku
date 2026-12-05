<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerListingCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function activeSeller(): array
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);

        $user->profile()->create([
            'phone' => '+628123456789',
            'phone_verified_at' => now(),
        ]);

        $shop = $user->shop()->create([
            'name' => 'Toko Kategori Test',
            'slug' => 'toko-kategori-test',
            'status' => 'active',
            'province' => 'BANTEN',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Test No. 1',
        ]);

        return [$user, $shop];
    }

    private function category(string $type, string $slug): Category
    {
        return Category::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'name' => ucfirst($slug),
                'type' => $type,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
    }

    public function test_category_list_contains_distinct_product_and_service_categories(): void
    {
        [$user] = $this->activeSeller();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/seller/listings/categories')
            ->assertOk();

        $categories = collect($response->json('categories'));
        $this->assertTrue($categories->contains(fn ($category) => $category['type'] === 'product'));
        $this->assertTrue($categories->contains(fn ($category) => $category['type'] === 'service'));
        $this->assertTrue($categories->contains(fn ($category) => $category['slug'] === 'tutoring'));
    }

    public function test_product_cannot_be_created_with_service_category(): void
    {
        [$user] = $this->activeSeller();
        $serviceCategory = $this->category('service', 'education-service');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Produk Salah Kategori',
                'description' => 'Pengujian validasi kategori',
                'category_id' => $serviceCategory->id,
                'type' => 'product',
                'price' => 10000,
                'status' => 'draft',
                'condition' => 'good',
                'stock' => 5,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_product_cannot_be_moved_to_service_category(): void
    {
        [$user] = $this->activeSeller();
        $productCategory = $this->category('product', 'books-product');
        $serviceCategory = $this->category('service', 'education-service');

        $created = $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Buku Pengujian',
                'description' => 'Listing produk untuk pengujian',
                'category_id' => $productCategory->id,
                'type' => 'product',
                'price' => 25000,
                'status' => 'draft',
                'condition' => 'good',
                'stock' => 5,
                'weight_grams' => 400,
            ])
            ->assertCreated();

        $listingId = $created->json('listing.id');

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/seller/listings/{$listingId}", [
                'category_id' => $serviceCategory->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');

        $this->assertDatabaseHas('listings', [
            'id' => $listingId,
            'category_id' => $productCategory->id,
        ]);
    }

    public function test_seller_can_edit_product_price_and_stock_including_zero_stock(): void
    {
        [$user] = $this->activeSeller();
        $category = $this->category('product', 'editable-product');
        $listingId = $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Produk untuk diedit',
                'description' => 'Listing untuk pengujian perubahan harga dan stok.',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 25000,
                'status' => 'active',
                'condition' => 'good',
                'stock' => 5,
                'weight_grams' => 400,
            ])
            ->assertCreated()
            ->json('listing.id');

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/seller/listings/{$listingId}", [
                'price' => 30000,
                'stock' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('listing.price', '30000.00')
            ->assertJsonPath('listing.product_detail.stock', 0);

        $this->assertDatabaseHas('listings', ['id' => $listingId, 'price' => 30000]);
        $this->assertDatabaseHas('product_details', ['listing_id' => $listingId, 'stock' => 0]);
    }

    public function test_seller_can_edit_each_variant_stock_and_listing_total(): void
    {
        [$user] = $this->activeSeller();
        $category = $this->category('product', 'fashion');
        $listing = $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Kaos untuk edit varian',
                'description' => 'Listing fashion untuk pengujian stok varian.',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 50000,
                'status' => 'active',
                'condition' => 'new',
                'stock' => 5,
                'weight_grams' => 300,
                'variant_options' => ['size' => ['M'], 'color' => ['Hitam']],
                'variants' => [['size' => 'M', 'color' => 'Hitam', 'stock' => 5]],
            ])
            ->assertCreated()
            ->json('listing');

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/seller/listings/{$listing['id']}", [
                'price' => 55000,
                'variants' => [
                    ['id' => $listing['variants'][0]['id'], 'stock' => 0],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('listing.product_detail.stock', 0)
            ->assertJsonPath('listing.variants.0.stock', 0);
    }

    public function test_vehicle_listing_saves_vehicle_details(): void
    {
        [$user] = $this->activeSeller();
        $category = $this->category('product', 'vehicles');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Toyota Avanza Test',
                'description' => 'Mobil untuk pengujian.',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 150000000,
                'status' => 'draft',
                'condition' => 'good',
                'stock' => 1,
                'weight_grams' => 1000000,
                'vehicle_brand' => 'Toyota',
                'vehicle_model' => 'Avanza',
                'vehicle_year' => 2022,
                'transmission' => 'automatic',
                'fuel_type' => 'petrol',
                'mileage_km' => 25000,
            ])
            ->assertCreated()
            ->assertJsonPath('listing.vehicle_detail.vehicle_brand', 'Toyota')
            ->assertJsonPath('listing.vehicle_detail.vehicle_model', 'Avanza');

        $this->assertDatabaseHas('vehicle_details', [
            'listing_id' => $response->json('listing.id'),
            'vehicle_brand' => 'Toyota',
            'vehicle_model' => 'Avanza',
            'vehicle_year' => 2022,
            'transmission' => 'automatic',
            'fuel_type' => 'petrol',
            'mileage_km' => 25000,
        ]);
    }

    public function test_property_listing_saves_property_details(): void
    {
        [$user] = $this->activeSeller();
        $category = $this->category('product', 'assets');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Rumah Test Serang',
                'description' => 'Properti untuk pengujian.',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 750000000,
                'status' => 'draft',
                'condition' => 'good',
                'stock' => 1,
                'property_type' => 'house',
                'land_area_sqm' => 120,
                'building_area_sqm' => 90,
                'bedrooms' => 3,
                'bathrooms' => 2,
                'location' => 'Serang, Banten',
                'address' => 'Jl. Pengujian No. 10',
            ])
            ->assertCreated()
            ->assertJsonPath('listing.property_detail.property_type', 'house')
            ->assertJsonPath('listing.property_detail.location', 'Serang, Banten');

        $this->assertDatabaseHas('property_details', [
            'listing_id' => $response->json('listing.id'),
            'property_type' => 'house',
            'land_area_sqm' => 120,
            'building_area_sqm' => 90,
            'bedrooms' => 3,
            'bathrooms' => 2,
            'location' => 'Serang, Banten',
        ]);
    }

    public function test_vehicle_fields_are_rejected_for_regular_product_category(): void
    {
        [$user] = $this->activeSeller();
        $category = $this->category('product', 'books-product');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Buku dengan data kendaraan',
                'description' => 'Data kendaraan tidak berlaku untuk buku.',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 25000,
                'status' => 'draft',
                'condition' => 'good',
                'stock' => 1,
                'vehicle_brand' => 'Toyota',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('vehicle_brand');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_product_stock_cannot_be_zero(): void
    {
        [$user] = $this->activeSeller();
        $category = $this->category('product', 'stock-product');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Produk Tanpa Stok',
                'description' => 'Stok nol harus ditolak.',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 10000,
                'status' => 'draft',
                'condition' => 'good',
                'stock' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('stock');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_fashion_variant_stock_cannot_be_zero(): void
    {
        [$user] = $this->activeSeller();
        $category = $this->category('product', 'fashion');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Kaos Stok Nol',
                'description' => 'Stok varian nol harus ditolak.',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 50000,
                'status' => 'draft',
                'condition' => 'new',
                'stock' => 1,
                'variant_options' => [
                    'size' => ['M'],
                    'color' => ['Hitam'],
                ],
                'variants' => [
                    ['size' => 'M', 'color' => 'Hitam', 'stock' => 0],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('variants.0.stock');

        $this->assertDatabaseCount('listings', 0);
    }

    public function test_service_listing_does_not_require_product_stock(): void
    {
        [$user] = $this->activeSeller();
        $category = $this->category('service', 'education-service');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Jasa Belajar Test',
                'description' => 'Layanan tidak memakai stok produk.',
                'category_id' => $category->id,
                'type' => 'service',
                'price' => 100000,
                'status' => 'draft',
                'dp_percentage' => 50,
                'free_revision_limit' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('listing.type', 'service');

        $this->assertDatabaseMissing('product_details', [
            'listing_id' => $response->json('listing.id'),
        ]);
        $this->assertDatabaseHas('service_details', [
            'listing_id' => $response->json('listing.id'),
        ]);
    }

    public function test_service_listing_requires_dp_between_thirty_and_seventy_percent(): void
    {
        [$user] = $this->activeSeller();
        $category = $this->category('service', 'education-service');

        foreach ([29, 71] as $percentage) {
            $this->actingAs($user, 'sanctum')
                ->postJson('/api/seller/listings', [
                    'title' => 'Layanan DP '.$percentage,
                    'description' => 'Layanan untuk menguji batas DP.',
                    'category_id' => $category->id,
                    'type' => 'service',
                    'price' => 100000,
                    'dp_percentage' => $percentage,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('dp_percentage');
        }

        $this->assertDatabaseCount('listings', 0);
    }
}
