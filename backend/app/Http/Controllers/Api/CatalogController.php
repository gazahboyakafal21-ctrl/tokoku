<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Review;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json(['categories' => $categories]);
    }

    public function shops(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = Shop::query()
            ->where('status', 'active')
            ->whereNull('suspended_at')
            ->select([
                'id',
                'name',
                'slug',
                'description',
                'logo',
                'province',
                'city',
            ])
            ->selectRaw(
                'CASE WHEN owner_last_seen_at >= ? THEN 1 ELSE 0 END as is_online',
                [now()->subMinutes(5)]
            )
            ->withCount([
                'listings as active_listings_count' => fn ($listings) => $listings
                    ->where('status', 'active'),
            ]);

        if (! empty($validated['search'])) {
            $search = '%'.$validated['search'].'%';
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', $search)
                    ->orWhere('description', 'like', $search)
                    ->orWhere('city', 'like', $search)
                    ->orWhere('province', 'like', $search);
            });
        }

        return response()->json([
            'shops' => $query->orderBy('name')->limit(20)->get(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'type' => ['nullable', 'in:product,service'],
            'sort' => ['nullable', 'in:newest,popular,price_low,price_high'],
            'shop_id' => ['nullable', 'integer', 'exists:shops,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Listing::query()
            ->where('status', 'active')
            ->whereHas('shop', fn ($shop) => $shop
                ->where('status', 'active')
                ->whereNull('suspended_at'))
            ->where(function ($listings) {
                $listings->where('type', 'service')
                    ->orWhereHas('productDetail', fn ($details) => $details->where('stock', '>', 0));
            })
            ->with([
                'shop:id,name,slug,status',
                'category:id,name,slug',
                'images',
                'productDetail',
                'serviceDetail',
                'variants',
            ]);

        if (! empty($validated['search'])) {
            $search = '%'.$validated['search'].'%';
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', $search)
                    ->orWhere('description', 'like', $search);
            });
        }

        if (! empty($validated['category'])) {
            $query->where('category_id', $validated['category']);
        }

        if (! empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (! empty($validated['shop_id'])) {
            $query->where('shop_id', $validated['shop_id']);
        }

        match ($validated['sort'] ?? 'newest') {
            'price_low' => $query->orderBy('price'),
            'price_high' => $query->orderByDesc('price'),
            'popular' => $query
                ->withSum([
                    'orderItems as sold_quantity' => fn ($items) => $items->whereHas(
                        'sellerOrder',
                        fn ($orders) => $orders->where('status', 'completed')
                    ),
                ], 'quantity')
                ->orderByDesc('sold_quantity')
                ->latest(),
            default => $query->latest(),
        };

        $pagination = $query->paginate($validated['per_page'] ?? 20);

        if (($validated['sort'] ?? 'newest') === 'popular') {
            $pagination->getCollection()->each(function ($listing) {
                $listing->setAttribute(
                    'sold_quantity',
                    (int) $listing->getAttribute('sold_quantity')
                );
            });
        }

        return response()->json($pagination);
    }

    public function show(string $slug): JsonResponse
    {
        $listing = Listing::query()
            ->where('slug', $slug)
            ->where('status', 'active')
            ->whereHas('shop', fn ($shop) => $shop
                ->where('status', 'active')
                ->whereNull('suspended_at'))
            ->where(function ($listings) {
                $listings->where('type', 'service')
                    ->orWhereHas('productDetail', fn ($details) => $details->where('stock', '>', 0));
            })
            ->with([
                'shop:id,name,slug,status,description,logo,public_contact,address_line,province,city,district,subdistrict,postal_code,owner_last_seen_at',
                'category:id,name,slug',
                'images',
                'productDetail',
                'serviceDetail',
                'variants',
            ])
            ->firstOrFail();

        if ($listing->shop) {
            $lastSeen = $listing->shop->owner_last_seen_at;
            $listing->shop->setAttribute(
                'is_online',
                $lastSeen?->greaterThanOrEqualTo(now()->subMinutes(5)) ?? false
            );
        }

        $shopReviews = Review::query()
            ->where('shop_id', $listing->shop_id)
            ->whereNull('listing_id')
            ->where('status', 'published');
        $ratingCount = (clone $shopReviews)->count();
        $ratingAverage = (clone $shopReviews)->avg('rating');
        $reviews = (clone $shopReviews)
            ->with('reviewer:id,name')
            ->latest()
            ->limit(10)
            ->get();

        $recommendationQuery = $this->recommendationQuery($listing);
        $recommendations = [
            'same_shop' => (clone $recommendationQuery)
                ->where('shop_id', $listing->shop_id)
                ->limit(4)
                ->get(),
            'other_shops' => (clone $recommendationQuery)
                ->where('shop_id', '!=', $listing->shop_id)
                ->limit(8)
                ->get(),
        ];

        return response()->json([
            'listing' => $listing,
            'shop_rating' => [
                'average' => round((float) ($ratingAverage ?? 0), 1),
                'count' => $ratingCount,
            ],
            'shop_reviews' => $reviews,
            'recommendations' => $recommendations,
        ]);
    }

    private function recommendationQuery(Listing $listing): Builder
    {
        return Listing::query()
            ->where('id', '!=', $listing->id)
            ->where('category_id', $listing->category_id)
            ->where('type', $listing->type)
            ->where('status', 'active')
            ->whereHas('shop', fn ($shop) => $shop
                ->where('status', 'active')
                ->whereNull('suspended_at'))
            ->where(function ($listings) {
                $listings->where('type', 'service')
                    ->orWhereHas('productDetail', fn ($details) => $details->where('stock', '>', 0));
            })
            ->with([
                'shop:id,name,slug,status',
                'category:id,name,slug',
                'images',
                'productDetail',
                'variants',
                'serviceDetail',
            ])
            ->withSum([
                'orderItems as sold_quantity' => fn ($items) => $items->whereHas(
                    'sellerOrder',
                    fn ($orders) => $orders->where('status', 'completed')
                ),
            ], 'quantity')
            ->orderByDesc('sold_quantity')
            ->latest();
    }
}
