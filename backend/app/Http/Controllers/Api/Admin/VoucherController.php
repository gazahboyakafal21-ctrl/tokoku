<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VoucherController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Voucher::query()
            ->withCount('claims')
            ->with(['creator:id,name', 'shop:id,name,slug'])
            ->latest();

        $category = trim((string) $request->query('category', ''));
        if ($category !== '' && array_key_exists($category, Voucher::CATEGORIES)) {
            $query->where('category', $category);
        }

        $scope = trim((string) $request->query('scope', ''));
        if ($scope === 'admin') {
            $query->whereNull('shop_id');
        } elseif ($scope === 'shop') {
            $query->whereNotNull('shop_id');
        }

        $status = trim((string) $request->query('status', ''));
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($subQuery) use ($search) {
                $subQuery->where('code', 'like', '%'.strtoupper($search).'%')
                    ->orWhere('name', 'like', '%'.$search.'%');
            });
        }

        $vouchers = $query->paginate(50);

        $shops = Shop::query()
            ->where('status', 'active')
            ->whereNull('suspended_at')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return response()->json(array_merge($vouchers->toArray(), [
            'categories' => array_values(Voucher::CATEGORIES),
            'shops' => $shops,
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $validTypes = $this->allowedDiscountTypes();

        $data = $request->validate([
            'code' => [
                'required', 'string', 'max:40',
                'regex:/^[A-Za-z0-9_-]+$/',
                'unique:vouchers,code',
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['nullable', 'string', Rule::in(array_keys(Voucher::CATEGORIES))],
            'category_label' => ['nullable', 'string', 'max:60'],
            'discount_mode' => ['nullable', 'string', Rule::in(Voucher::DISCOUNT_MODES)],
            'discount_type' => ['nullable', 'string', Rule::in($validTypes)],
            'discount_value' => ['nullable', 'numeric', 'min:1'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:1'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_claims' => ['nullable', 'integer', 'min:1'],
            'new_user_only' => ['sometimes', 'boolean'],
            'shop_id' => ['nullable', 'integer', 'exists:shops,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        [$category, $mode, $discountType] = $this->resolveCategoryAndMode(
            $data['category'] ?? null,
            $data['discount_mode'] ?? null,
            $data['discount_type'] ?? null
        );

        $discountValue = $data['discount_value'] ?? 50;
        if ($mode === 'percent' && (float) $discountValue > 100) {
            throw ValidationException::withMessages([
                'discount_value' => ['Potongan persentase maksimal 100%.'],
            ]);
        }

        $payload = [
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'category' => $category,
            'category_label' => isset($data['category_label']) && trim((string) $data['category_label']) !== ''
                ? trim((string) $data['category_label'])
                : null,
            'discount_type' => $discountType,
            'discount_value' => $discountValue,
            'max_discount_amount' => $data['max_discount_amount'] ?? null,
            'min_order_amount' => $data['min_order_amount'] ?? 0,
            'max_claims' => $data['max_claims'] ?? null,
            'new_user_only' => $request->has('new_user_only') ? $request->boolean('new_user_only') : true,
            'shop_id' => $data['shop_id'] ?? null,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'is_active' => false,
            'created_by' => $request->user()->id,
        ];

        if ($request->boolean('is_active')) {
            $payload['is_active'] = true;
            $this->ensureActivationRequirements($payload, $mode);
        }

        $voucher = Voucher::query()->create($payload);

        return response()->json([
            'message' => 'Voucher berhasil dibuat.',
            'voucher' => $voucher->load(['creator:id,name', 'shop:id,name,slug'])->loadCount('claims'),
        ], 201);
    }

    public function update(Request $request, int $voucherId): JsonResponse
    {
        $voucher = Voucher::query()->findOrFail($voucherId);
        $validTypes = $this->allowedDiscountTypes();

        $data = $request->validate([
            'code' => [
                'sometimes', 'required', 'string', 'max:40',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('vouchers', 'code')->ignore($voucher->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'category' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(Voucher::CATEGORIES))],
            'category_label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'discount_mode' => ['sometimes', 'nullable', 'string', Rule::in(Voucher::DISCOUNT_MODES)],
            'discount_type' => ['sometimes', 'nullable', 'string', Rule::in($validTypes)],
            'discount_value' => ['sometimes', 'required', 'numeric', 'min:1'],
            'max_discount_amount' => ['sometimes', 'nullable', 'numeric', 'min:1'],
            'min_order_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'max_claims' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'new_user_only' => ['sometimes', 'boolean'],
            'shop_id' => ['sometimes', 'nullable', 'integer', 'exists:shops,id'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }

        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        if (array_key_exists('category_label', $data)) {
            $trimmedLabel = trim((string) ($data['category_label'] ?? ''));
            $data['category_label'] = $trimmedLabel !== '' ? $trimmedLabel : null;
        }

        if (
            array_key_exists('category', $data)
            || array_key_exists('discount_mode', $data)
            || array_key_exists('discount_type', $data)
        ) {
            [$category, $mode, $discountType] = $this->resolveCategoryAndMode(
                $data['category'] ?? $voucher->resolvedCategory(),
                $data['discount_mode'] ?? $voucher->resolvedMode(),
                $data['discount_type'] ?? null
            );
            $data['category'] = $category;
            $data['discount_type'] = $discountType;
        } else {
            $mode = $voucher->resolvedMode();
        }

        unset($data['discount_mode']);

        $effectiveDiscountValue = $data['discount_value'] ?? $voucher->discount_value;
        if ($mode === 'percent' && (float) $effectiveDiscountValue > 100) {
            throw ValidationException::withMessages([
                'discount_value' => ['Potongan persentase maksimal 100%.'],
            ]);
        }

        $merged = array_merge($voucher->getAttributes(), $data);

        if (($data['is_active'] ?? $voucher->is_active)) {
            $this->ensureActivationRequirements($merged, $mode);

            if (
                ! empty($merged['starts_at']) &&
                ! empty($merged['ends_at']) &&
                strtotime((string) $merged['ends_at']) < strtotime((string) $merged['starts_at'])
            ) {
                throw ValidationException::withMessages([
                    'ends_at' => ['Tanggal berakhir tidak boleh sebelum tanggal mulai.'],
                ]);
            }
        }

        $voucher->fill($data)->save();

        return response()->json([
            'message' => 'Pengaturan voucher berhasil diperbarui.',
            'voucher' => $voucher->fresh()->load(['creator:id,name', 'shop:id,name,slug'])->loadCount('claims'),
        ]);
    }

    public function destroy(int $voucherId): JsonResponse
    {
        $voucher = Voucher::query()->withCount('claims')->findOrFail($voucherId);

        if ($voucher->claims_count > 0) {
            throw ValidationException::withMessages([
                'voucher' => ['Voucher yang sudah pernah diklaim pengguna tidak dapat dihapus. Nonaktifkan statusnya sebagai gantinya.'],
            ]);
        }

        $voucher->delete();

        return response()->json([
            'message' => 'Voucher berhasil dihapus.',
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function allowedDiscountTypes(): array
    {
        $types = [];
        foreach (array_keys(Voucher::CATEGORIES) as $category) {
            foreach (Voucher::DISCOUNT_MODES as $mode) {
                $types[] = $category.'_'.$mode;
            }
        }

        return $types;
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolveCategoryAndMode(?string $category, ?string $mode, ?string $discountType): array
    {
        if (is_string($discountType) && $discountType !== '') {
            $resolvedMode = str_ends_with($discountType, '_fixed') ? 'fixed' : 'percent';
            $resolvedCategory = preg_replace('/_(percent|fixed)$/', '', $discountType) ?: 'shipping';
            if (! isset(Voucher::CATEGORIES[$resolvedCategory])) {
                $resolvedCategory = 'shipping';
            }

            return [$resolvedCategory, $resolvedMode, $resolvedCategory.'_'.$resolvedMode];
        }

        $resolvedCategory = ($category && isset(Voucher::CATEGORIES[$category])) ? $category : 'shipping';
        $resolvedMode = ($mode && in_array($mode, Voucher::DISCOUNT_MODES, true)) ? $mode : 'percent';

        return [$resolvedCategory, $resolvedMode, $resolvedCategory.'_'.$resolvedMode];
    }

    private function ensureActivationRequirements(array $data, string $mode): void
    {
        $errors = [];

        if ($mode === 'percent' && empty($data['max_discount_amount'])) {
            $errors['max_discount_amount'] =
                ['Tentukan batas maksimal potongan sebelum mengaktifkan voucher persentase.'];
        }

        if (empty($data['max_claims'])) {
            $errors['max_claims'] =
                ['Tentukan kuota klaim sebelum mengaktifkan voucher.'];
        }

        if (empty($data['ends_at'])) {
            $errors['ends_at'] =
                ['Tentukan tanggal berakhir sebelum mengaktifkan voucher.'];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
