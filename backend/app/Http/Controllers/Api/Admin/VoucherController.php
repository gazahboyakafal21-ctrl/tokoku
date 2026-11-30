<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VoucherController extends Controller
{
    public function index(): JsonResponse
    {
        $vouchers = Voucher::query()
            ->withCount('claims')
            ->with('creator:id,name')
            ->latest()
            ->paginate(20);

        return response()->json($vouchers);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => [
                'required', 'string', 'max:40',
                'regex:/^[A-Za-z0-9_-]+$/',
                'unique:vouchers,code',
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:1'],
            'max_claims' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['name'] = trim($data['name']);
        $data['discount_type'] = 'shipping_percent';
        $data['discount_value'] = 50;
        $data['new_user_only'] = true;
        $data['is_active'] = false;
        $data['created_by'] = $request->user()->id;

        if (($request->boolean('is_active'))) {
            $data['is_active'] = true;
            $this->ensureActivationRequirements($data);
        }

        $voucher = Voucher::query()->create($data);

        return response()->json([
            'message' => 'Voucher berhasil dibuat.',
            'voucher' => $voucher->load('creator:id,name'),
        ], 201);
    }

    public function update(Request $request, int $voucherId): JsonResponse
    {
        $voucher = Voucher::query()->findOrFail($voucherId);

        $data = $request->validate([
            'code' => [
                'sometimes', 'required', 'string', 'max:40',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('vouchers', 'code')->ignore($voucher->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'max_discount_amount' => ['sometimes', 'nullable', 'numeric', 'min:1'],
            'max_claims' => ['sometimes', 'nullable', 'integer', 'min:1'],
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

        $merged = array_merge($voucher->getAttributes(), $data);

        if (($data['is_active'] ?? $voucher->is_active)) {
            $this->ensureActivationRequirements($merged);

            if (
                !empty($merged['starts_at']) &&
                !empty($merged['ends_at']) &&
                strtotime($merged['ends_at']) < strtotime($merged['starts_at'])
            ) {
                throw ValidationException::withMessages([
                    'ends_at' => ['Tanggal berakhir tidak boleh sebelum tanggal mulai.'],
                ]);
            }
        }

        $voucher->fill($data)->save();

        return response()->json([
            'message' => 'Pengaturan voucher berhasil diperbarui.',
            'voucher' => $voucher->fresh()->load('creator:id,name'),
        ]);
    }

    private function ensureActivationRequirements(array $data): void
    {
        $errors = [];

        if (empty($data['max_discount_amount'])) {
            $errors['max_discount_amount'] =
                ['Tentukan batas maksimal potongan sebelum mengaktifkan voucher.'];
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
