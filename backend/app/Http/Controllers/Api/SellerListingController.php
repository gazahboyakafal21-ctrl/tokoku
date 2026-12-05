<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SellerListingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;

        if (! $shop) {
            return response()->json(['message' => 'Buat toko terlebih dahulu.', 'listings' => []], 404);
        }

        $listings = Listing::query()
            ->where('shop_id', $shop->id)
            ->with([
                'category:id,name,slug',
                'images',
                'productDetail',
                'serviceDetail',
                'variants',
                'vehicleDetail',
                'propertyDetail',
            ])
            ->latest()
            ->paginate(20);

        return response()->json($listings);
    }

    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'type', 'parent_id']);

        return response()->json(['categories' => $categories]);
    }

    public function store(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;

        if (! $shop?->isAvailable()) {
            return response()->json([
                'message' => 'Toko harus disetujui dan aktif sebelum dapat menambah produk atau layanan.',
            ], 403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'type' => ['required', 'in:product,service'],
            'price' => ['required', 'numeric', 'min:0'],
            'status' => ['sometimes', 'in:draft,active,paused'],
            'condition' => ['required_if:type,product', 'nullable', 'in:new,like_new,good,fair'],
            'brand' => ['nullable', 'string', 'max:100'],
            'stock' => ['required_if:type,product', 'nullable', 'integer', 'min:1', 'max:100000'],
            'variant_options' => ['sometimes', 'array'],
            'variant_options.size' => ['sometimes', 'array', 'min:1', 'max:10'],
            'variant_options.size.*' => ['required', 'string', 'max:50', 'distinct'],
            'variant_options.color' => ['sometimes', 'array', 'min:1', 'max:10'],
            'variant_options.color.*' => ['required', 'string', 'max:50', 'distinct'],
            'variants' => ['sometimes', 'array', 'max:100'],
            'variants.*.size' => ['nullable', 'string', 'max:50'],
            'variants.*.color' => ['nullable', 'string', 'max:50'],
            'variants.*.stock' => ['required', 'integer', 'min:1', 'max:100000'],
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'dp_percentage' => ['required_if:type,service', 'numeric', 'min:30', 'max:70'],
            'free_revision_limit' => ['nullable', 'integer', 'min:0', 'max:100'],
            'images' => ['nullable', 'array', 'max:6'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $category = Category::query()->with('parent')->findOrFail($validated['category_id']);
        $categoryType = $category->parent?->type ?? $category->type;

        if ($categoryType !== $validated['type']) {
            throw ValidationException::withMessages([
                'category_id' => ['Kategori tidak sesuai dengan jenis produk atau layanan.'],
            ]);
        }

        $categorySlug = $category->parent?->slug ?? $category->slug;
        $isElectronics = $categorySlug === 'electronics';
        $isFashion = $categorySlug === 'fashion';
        $isVehicle = $validated['type'] === 'product' && $categorySlug === 'vehicles';
        $isProperty = $validated['type'] === 'product' && $categorySlug === 'assets';
        $isPhysicalProduct = $validated['type'] === 'product' && ! $isProperty;

        $categorySpecificRules = [
            'weight_grams' => $isPhysicalProduct
                ? ['required', 'integer', 'min:1', 'max:1000000']
                : ['nullable', 'integer', 'min:1', 'max:1000000'],
            'vehicle_brand' => $isVehicle ? ['required', 'string', 'max:100'] : ['prohibited'],
            'vehicle_model' => $isVehicle ? ['required', 'string', 'max:100'] : ['prohibited'],
            'vehicle_year' => $isVehicle
                ? ['required', 'integer', 'min:1900', 'max:'.(now()->year + 1)]
                : ['prohibited'],
            'transmission' => $isVehicle
                ? ['required', 'in:manual,automatic,cvt,other']
                : ['prohibited'],
            'fuel_type' => $isVehicle
                ? ['required', 'in:petrol,diesel,hybrid,electric,other']
                : ['prohibited'],
            'mileage_km' => $isVehicle
                ? ['required', 'integer', 'min:0', 'max:10000000']
                : ['prohibited'],

            'property_type' => $isProperty
                ? ['required', 'in:house,land,building']
                : ['prohibited'],
            'land_area_sqm' => $isProperty
                ? ['required', 'numeric', 'min:0.01', 'max:100000000']
                : ['prohibited'],
            'building_area_sqm' => $isProperty
                ? ($request->input('property_type') === 'land'
                    ? ['prohibited']
                    : ['required', 'numeric', 'min:0.01', 'max:100000000'])
                : ['prohibited'],
            'bedrooms' => $isProperty
                ? ['prohibited_unless:property_type,house', 'required_if:property_type,house', 'integer', 'min:0', 'max:1000']
                : ['prohibited'],
            'bathrooms' => $isProperty
                ? ['prohibited_unless:property_type,house', 'required_if:property_type,house', 'integer', 'min:0', 'max:1000']
                : ['prohibited'],
            'location' => $isProperty ? ['required', 'string', 'max:255'] : ['prohibited'],
            'address' => $isProperty ? ['nullable', 'string', 'max:2000'] : ['prohibited'],
        ];

        $validated = array_merge($validated, $request->validate($categorySpecificRules));

        if ($validated['type'] === 'product' && $isElectronics && trim((string) ($validated['brand'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'brand' => ['Merek wajib diisi untuk kategori elektronik.'],
            ]);
        }

        $variantRows = $this->validatedVariants($validated, $isFashion);
        $totalVariantStock = array_sum(array_column($variantRows, 'stock'));
        if ($totalVariantStock > 100000) {
            throw ValidationException::withMessages([
                'variants' => ['Total stok seluruh varian tidak boleh melebihi 100.000.'],
            ]);
        }

        $listing = DB::transaction(function () use (
            $shop,
            $validated,
            $request,
            $variantRows,
            $totalVariantStock,
            $isVehicle,
            $isProperty
        ) {
            $shop = Shop::query()->lockForUpdate()->find($shop->id);
            if (! $shop?->isAvailable()) {
                abort(403, 'Toko harus disetujui dan aktif sebelum dapat menambah produk atau layanan.');
            }

            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug;
            $number = 2;

            while (Listing::query()->where('shop_id', $shop->id)->where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$number++;
            }

            $listing = Listing::create([
                'shop_id' => $shop->id,
                'category_id' => $validated['category_id'],
                'type' => $validated['type'],
                'title' => $validated['title'],
                'slug' => $slug,
                'description' => $validated['description'],
                'price' => $validated['price'],
                'status' => $validated['status'] ?? 'draft',
            ]);

            if ($validated['type'] === 'product') {
                $listing->productDetail()->create([
                    'condition' => $validated['condition'],
                    'brand' => isset($validated['brand']) ? trim($validated['brand']) : null,
                    'stock' => $variantRows ? $totalVariantStock : $validated['stock'],
                    'weight_grams' => $isProperty ? null : $validated['weight_grams'],
                ]);
                foreach ($variantRows as $variant) {
                    $listing->variants()->create($variant);
                }
            } else {
                $listing->serviceDetail()->create([
                    'dp_percentage' => $validated['dp_percentage'],
                    'free_revision_limit' => $validated['free_revision_limit'] ?? 0,
                ]);
            }

            if ($isVehicle) {
                $listing->vehicleDetail()->create([
                    'vehicle_brand' => $validated['vehicle_brand'],
                    'vehicle_model' => $validated['vehicle_model'],
                    'vehicle_year' => $validated['vehicle_year'],
                    'transmission' => $validated['transmission'],
                    'fuel_type' => $validated['fuel_type'],
                    'mileage_km' => $validated['mileage_km'],
                ]);
            }

            if ($isProperty) {
                $listing->propertyDetail()->create([
                    'property_type' => $validated['property_type'],
                    'land_area_sqm' => $validated['land_area_sqm'],
                    'building_area_sqm' => $validated['building_area_sqm'] ?? null,
                    'bedrooms' => $validated['bedrooms'] ?? null,
                    'bathrooms' => $validated['bathrooms'] ?? null,
                    'location' => $validated['location'],
                    'address' => $validated['address'] ?? null,
                ]);
            }

            foreach ($request->file('images', []) as $index => $image) {
                $path = $image->store('listings', 'public');
                $listing->images()->create([
                    'image_path' => $path,
                    'alt_text' => $validated['title'],
                    'sort_order' => $index,
                    'is_primary' => $index === 0,
                ]);
            }

            return $listing;
        });

        return response()->json([
            'message' => 'Produk atau layanan berhasil dibuat.',
            'listing' => $listing->load([
                'category', 'images', 'productDetail', 'serviceDetail', 'variants',
                'vehicleDetail', 'propertyDetail',
            ]),
        ], 201);
    }

    public function update(Request $request, int $listingId): JsonResponse
    {
        $shop = $request->user()->shop;
        if (! $shop?->isAvailable()) {
            abort(403, 'Toko tidak aktif atau sedang ditangguhkan.');
        }

        $listing = Listing::query()
            ->whereKey($listingId)
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'required', 'string', 'max:5000'],
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'status' => ['sometimes', 'required', 'in:draft,active,paused'],
            'condition' => ['sometimes', 'in:new,like_new,good,fair'],
            'stock' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'variants' => ['sometimes', 'array', 'min:1', 'max:100'],
            'variants.*.id' => ['required', 'integer', 'distinct'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'dp_percentage' => ['sometimes', 'required', 'numeric', 'min:30', 'max:70'],
            'free_revision_limit' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $effectiveCategory = null;
        if (isset($validated['category_id'])) {
            $effectiveCategory = Category::query()
                ->with('parent')
                ->findOrFail($validated['category_id']);
            $categoryType = $effectiveCategory->parent?->type ?? $effectiveCategory->type;

            if ($categoryType !== $listing->type) {
                throw ValidationException::withMessages([
                    'category_id' => ['Kategori tidak sesuai dengan jenis listing ini.'],
                ]);
            }
        } else {
            $effectiveCategory = $listing->category()->with('parent')->first();
        }

        $effectiveCategorySlug = $effectiveCategory?->parent?->slug ?? $effectiveCategory?->slug;
        $isPhysicalProduct = $listing->type === 'product' && $effectiveCategorySlug !== 'assets';
        if ($isPhysicalProduct) {
            if (array_key_exists('weight_grams', $validated) && $validated['weight_grams'] === null) {
                throw ValidationException::withMessages([
                    'weight_grams' => ['Berat produk wajib diisi untuk produk kategori selain Aset.'],
                ]);
            }

            $existingWeight = (int) ($listing->productDetail?->weight_grams ?? 0);
            if (isset($validated['category_id']) && ! array_key_exists('weight_grams', $validated) && $existingWeight < 1) {
                throw ValidationException::withMessages([
                    'weight_grams' => ['Berat produk wajib diisi untuk produk kategori selain Aset.'],
                ]);
            }
        }

        DB::transaction(function () use ($listing, $validated, $shop) {
            $lockedShop = Shop::query()->lockForUpdate()->find($shop->id);
            if (! $lockedShop?->isAvailable()) {
                abort(403, 'Toko tidak aktif atau sedang ditangguhkan.');
            }

            if (isset($validated['title'])) {
                $baseSlug = Str::slug($validated['title']);
                $slug = $baseSlug;
                $number = 2;
                while (Listing::query()
                    ->where('shop_id', $listing->shop_id)
                    ->whereKeyNot($listing->id)
                    ->where('slug', $slug)
                    ->exists()) {
                    $slug = $baseSlug.'-'.$number++;
                }
                $validated['slug'] = $slug;
            }

            $listing->fill(collect($validated)->only([
                'title', 'slug', 'description', 'category_id', 'price', 'status',
            ])->all());
            $listing->save();

            if ($listing->type === 'product' && $listing->productDetail) {
                if (isset($validated['variants'])) {
                    $totalStock = array_sum(array_column($validated['variants'], 'stock'));
                    if ($totalStock > 100000) {
                        throw ValidationException::withMessages([
                            'variants' => ['Total stok seluruh varian tidak boleh melebihi 100.000.'],
                        ]);
                    }

                    $variantIds = collect($validated['variants'])->pluck('id')->map(fn ($id) => (int) $id);
                    $listingVariantIds = $listing->variants()->lockForUpdate()->pluck('id');
                    if ($variantIds->sort()->values()->all() !== $listingVariantIds->sort()->values()->all()) {
                        throw ValidationException::withMessages([
                            'variants' => ['Varian yang diperbarui tidak sesuai dengan produk ini.'],
                        ]);
                    }

                    foreach ($validated['variants'] as $variant) {
                        $listing->variants()->whereKey($variant['id'])->update([
                            'stock' => $variant['stock'],
                        ]);
                    }
                }

                $variantStock = isset($validated['variants'])
                    ? $listing->variants()->sum('stock')
                    : null;
                $listing->productDetail()->update([
                    'condition' => $validated['condition'] ?? $listing->productDetail->condition,
                    'stock' => $variantStock ?? $validated['stock'] ?? $listing->productDetail->stock,
                    'weight_grams' => array_key_exists('weight_grams', $validated)
                        ? $validated['weight_grams']
                        : $listing->productDetail->weight_grams,
                ]);
            }

            if ($listing->type === 'service') {
                $serviceDetail = $listing->serviceDetail()->firstOrNew();
                $serviceDetail->dp_percentage = array_key_exists('dp_percentage', $validated)
                    ? $validated['dp_percentage']
                    : $serviceDetail->dp_percentage;
                $serviceDetail->free_revision_limit = $validated['free_revision_limit']
                    ?? $serviceDetail->free_revision_limit
                    ?? 0;
                $serviceDetail->save();
            }
        });

        return response()->json([
            'message' => 'Produk atau layanan berhasil diperbarui.',
            'listing' => $listing->load([
                'category', 'images', 'productDetail', 'serviceDetail', 'variants',
                'vehicleDetail', 'propertyDetail',
            ]),
        ]);
    }

    public function destroy(Request $request, int $listingId): JsonResponse
    {
        $shop = $request->user()->shop;
        if (! $shop?->isAvailable()) {
            abort(403, 'Toko tidak aktif atau sedang ditangguhkan.');
        }

        $imagePaths = DB::transaction(function () use ($shop, $listingId) {
            $lockedShop = Shop::query()->lockForUpdate()->find($shop->id);
            if (! $lockedShop?->isAvailable()) {
                abort(403, 'Toko tidak aktif atau sedang ditangguhkan.');
            }

            $listing = Listing::query()
                ->whereKey($listingId)
                ->where('shop_id', $shop->id)
                ->with('images')
                ->firstOrFail();
            $imagePaths = $listing->images->pluck('image_path')->all();
            $listing->delete();

            return $imagePaths;
        });

        foreach ($imagePaths as $imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        return response()->json(['message' => 'Produk atau layanan berhasil dihapus.']);
    }

    private function validatedVariants(array $validated, bool $isFashion): array
    {
        $options = $validated['variant_options'] ?? [];
        $submittedVariants = $validated['variants'] ?? [];
        $sizes = array_values(array_unique(array_map('trim', $options['size'] ?? [])));
        $colors = array_values(array_unique(array_map('trim', $options['color'] ?? [])));

        if (! $isFashion && ($sizes || $colors || $submittedVariants)) {
            throw ValidationException::withMessages([
                'variants' => ['Varian ukuran dan warna hanya tersedia untuk kategori fashion.'],
            ]);
        }

        if (! $sizes && ! $colors) {
            if ($submittedVariants) {
                throw ValidationException::withMessages([
                    'variants' => ['Tambahkan ukuran atau warna sebelum mengatur stok varian.'],
                ]);
            }

            return [];
        }

        $expected = [];
        foreach ($sizes ?: [null] as $size) {
            foreach ($colors ?: [null] as $color) {
                $expected[json_encode([$size, $color])] = [
                    'attributes' => array_filter([
                        'size' => $size,
                        'color' => $color,
                    ], static fn ($value) => $value !== null),
                ];
            }
        }

        $normalized = [];
        foreach ($submittedVariants as $variant) {
            $size = isset($variant['size']) ? trim($variant['size']) : null;
            $color = isset($variant['color']) ? trim($variant['color']) : null;
            $key = json_encode([$size, $color]);
            if (! isset($expected[$key]) || isset($normalized[$key])) {
                throw ValidationException::withMessages([
                    'variants' => ['Setiap kombinasi ukuran dan warna harus diisi tepat satu kali.'],
                ]);
            }

            $normalized[$key] = [
                'attributes' => $expected[$key]['attributes'],
                'stock' => (int) $variant['stock'],
            ];
        }

        if (count($normalized) !== count($expected)) {
            throw ValidationException::withMessages([
                'variants' => ['Stok harus diatur untuk setiap kombinasi ukuran dan warna.'],
            ]);
        }

        return array_values($normalized);
    }
}
