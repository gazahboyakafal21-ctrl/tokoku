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
            ->with(['category:id,name,slug', 'images', 'productDetail', 'serviceDetail', 'variants'])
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
            'stock' => ['required_if:type,product', 'nullable', 'integer', 'min:0', 'max:100000'],
            'variant_options' => ['sometimes', 'array'],
            'variant_options.size' => ['sometimes', 'array', 'min:1', 'max:10'],
            'variant_options.size.*' => ['required', 'string', 'max:50', 'distinct'],
            'variant_options.color' => ['sometimes', 'array', 'min:1', 'max:10'],
            'variant_options.color.*' => ['required', 'string', 'max:50', 'distinct'],
            'variants' => ['sometimes', 'array', 'max:100'],
            'variants.*.size' => ['nullable', 'string', 'max:50'],
            'variants.*.color' => ['nullable', 'string', 'max:50'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'dp_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'free_revision_limit' => ['nullable', 'integer', 'min:0', 'max:100'],
            'images' => ['nullable', 'array', 'max:6'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $category = Category::query()->with('parent')->findOrFail($validated['category_id']);
        $categorySlug = $category->parent?->slug ?? $category->slug;
        $isElectronics = $categorySlug === 'electronics';
        $isFashion = $categorySlug === 'fashion';

        if ($validated['type'] === 'product' && $isElectronics && trim((string) ($validated['brand'] ?? '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'brand' => ['Merek wajib diisi untuk kategori elektronik.'],
            ]);
        }

        $variantRows = $this->validatedVariants($validated, $isFashion);
        $totalVariantStock = array_sum(array_column($variantRows, 'stock'));
        if ($totalVariantStock > 100000) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'variants' => ['Total stok seluruh varian tidak boleh melebihi 100.000.'],
            ]);
        }

        $listing = DB::transaction(function () use ($shop, $validated, $request, $variantRows, $totalVariantStock) {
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
                    'weight_grams' => $validated['weight_grams'] ?? null,
                ]);
                foreach ($variantRows as $variant) {
                    $listing->variants()->create($variant);
                }
            } else {
                $listing->serviceDetail()->create([
                    'dp_percentage' => $validated['dp_percentage'] ?? null,
                    'free_revision_limit' => $validated['free_revision_limit'] ?? 0,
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
            'listing' => $listing->load(['category', 'images', 'productDetail', 'serviceDetail', 'variants']),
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
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'dp_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'free_revision_limit' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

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
                $listing->productDetail()->update([
                    'condition' => $validated['condition'] ?? $listing->productDetail->condition,
                    'stock' => $validated['stock'] ?? $listing->productDetail->stock,
                    'weight_grams' => array_key_exists('weight_grams', $validated)
                        ? $validated['weight_grams']
                        : $listing->productDetail->weight_grams,
                ]);
            }

            if ($listing->type === 'service' && $listing->serviceDetail) {
                $listing->serviceDetail()->update([
                    'dp_percentage' => array_key_exists('dp_percentage', $validated)
                        ? $validated['dp_percentage']
                        : $listing->serviceDetail->dp_percentage,
                    'free_revision_limit' => $validated['free_revision_limit']
                        ?? $listing->serviceDetail->free_revision_limit,
                ]);
            }
        });

        return response()->json([
            'message' => 'Produk atau layanan berhasil diperbarui.',
            'listing' => $listing->load(['category', 'images', 'productDetail', 'serviceDetail', 'variants']),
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
            throw \Illuminate\Validation\ValidationException::withMessages([
                'variants' => ['Varian ukuran dan warna hanya tersedia untuk kategori fashion.'],
            ]);
        }

        if (! $sizes && ! $colors) {
            if ($submittedVariants) {
                throw \Illuminate\Validation\ValidationException::withMessages([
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
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'variants' => ['Setiap kombinasi ukuran dan warna harus diisi tepat satu kali.'],
                ]);
            }

            $normalized[$key] = [
                'attributes' => $expected[$key]['attributes'],
                'stock' => (int) $variant['stock'],
            ];
        }

        if (count($normalized) !== count($expected)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'variants' => ['Stok harus diatur untuk setiap kombinasi ukuran dan warna.'],
            ]);
        }

        return array_values($normalized);
    }
}
