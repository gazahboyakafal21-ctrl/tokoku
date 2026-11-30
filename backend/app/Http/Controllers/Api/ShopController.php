<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SellerPayoutAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShopController extends Controller
{
    private const PAYOUT_DESTINATION_CODES = [
        'bca',
        'bni',
        'bri',
        'mandiri',
        'permata',
        'cimb',
        'bsi',
        'btn',
        'danamon',
        'gopay',
        'ovo',
    ];

    private const EWALLET_CODES = ['gopay', 'ovo'];

    public function show(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;
        $appealSubmitted = $shop
            ? $shop->suspensionAppeals()->where('status', 'submitted')->exists()
            : false;

        return response()->json([
            'has_shop' => (bool) $shop,
            'shop' => $shop,
            'appeal_submitted' => $appealSubmitted,
            'payout_account' => $shop?->payoutAccount
                ? $this->maskedPayoutAccount($shop->payoutAccount)
                : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->status !== 'active') {
            return response()->json([
                'message' => 'Akun belum aktif. Selesaikan verifikasi akun terlebih dahulu.',
            ], 403);
        }

        if (! $user->email_verified_at || ! $user->profile?->phone) {
            return response()->json([
                'message' => 'Email dan nomor HP harus tersedia sebelum membuat toko.',
            ], 403);
        }

        if ($user->shop()->exists()) {
            return response()->json([
                'message' => 'Akun ini sudah memiliki toko.',
                'shop' => $user->shop,
            ], 409);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'nullable',
                'string',
                'max:170',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('shops', 'slug'),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'public_contact' => ['nullable', 'string', 'max:100'],
            'payout_bank_code' => ['required', 'string', Rule::in(self::PAYOUT_DESTINATION_CODES)],
            'payout_account_holder' => ['required', 'string', 'max:100'],
            'payout_account_number' => $this->payoutAccountNumberRules($request->input('payout_bank_code')),
            'province' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'subdistrict' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'regex:/^[0-9]{5}$/'],
            'address_line' => ['required', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $slug = Str::slug($validated['slug'] ?? $validated['name']);

        if ($slug === '') {
            return response()->json([
                'message' => 'Nama toko tidak dapat digunakan sebagai alamat toko.',
            ], 422);
        }

        if (DB::table('shops')->where('slug', $slug)->exists()) {
            return response()->json([
                'message' => 'Username/alamat toko sudah digunakan. Silakan pilih yang lain.',
                'errors' => ['slug' => ['Alamat toko sudah digunakan.']],
            ], 422);
        }

        $logoPath = null;

        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('shops/logos', 'public');
        }

        try {
            $shop = DB::transaction(function () use ($user, $validated, $slug, $logoPath) {
                if ($user->shop()->lockForUpdate()->exists()) {
                    abort(409, 'Akun ini sudah memiliki toko.');
                }

                $shop = $user->shop()->create([
                    'name' => $validated['name'],
                    'slug' => $slug,
                    'description' => $validated['description'] ?? null,
                    'public_contact' => $validated['public_contact'] ?? null,
                    'logo' => $logoPath,
                    'status' => 'pending',
                    'province' => $validated['province'],
                    'city' => $validated['city'],
                    'district' => $validated['district'],
                    'subdistrict' => $validated['subdistrict'],
                    'postal_code' => $validated['postal_code'],
                    'address_line' => $validated['address_line'],
                ]);

                $shop->payoutAccount()->create([
                    'bank_code' => $validated['payout_bank_code'],
                    'account_holder' => trim($validated['payout_account_holder']),
                    'account_number' => $validated['payout_account_number'],
                ]);

                return $shop;
            });
        } catch (\Throwable $error) {
            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }

            throw $error;
        }

        return response()->json([
            'message' => 'Toko berhasil dibuat. Toko sedang menunggu proses persetujuan.',
            'shop' => $shop,
            'payout_account' => $this->maskedPayoutAccount($shop->payoutAccount()->firstOrFail()),
        ], 201);
    }

    public function updateDetails(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'province' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'subdistrict' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'regex:/^[0-9]{5}$/'],
            'address_line' => ['required', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['sometimes', 'boolean'],
        ]);

        if ($request->boolean('remove_logo') && $request->hasFile('logo')) {
            throw ValidationException::withMessages([
                'logo' => ['Pilih logo baru atau hapus logo yang ada, bukan keduanya.'],
            ]);
        }

        $shop = $request->user()->shop;

        if (! $shop) {
            return response()->json(['message' => 'Toko belum tersedia.'], 404);
        }

        $previousLogo = $shop->logo;
        $newLogo = $request->hasFile('logo')
            ? $request->file('logo')->store('shops/logos', 'public')
            : null;

        try {
            $shop->forceFill([
                'name' => trim($validated['name']),
                'description' => isset($validated['description'])
                    ? trim($validated['description'])
                    : null,
                'province' => trim($validated['province']),
                'city' => trim($validated['city']),
                'district' => trim($validated['district']),
                'subdistrict' => trim($validated['subdistrict']),
                'postal_code' => $validated['postal_code'],
                'address_line' => trim($validated['address_line']),
                'logo' => $newLogo
                    ?? ($request->boolean('remove_logo') ? null : $previousLogo),
            ])->save();
        } catch (\Throwable $error) {
            if ($newLogo) {
                Storage::disk('public')->delete($newLogo);
            }

            throw $error;
        }

        if (($newLogo || $request->boolean('remove_logo')) && $previousLogo) {
            Storage::disk('public')->delete($previousLogo);
        }

        return response()->json([
            'message' => 'Detail toko berhasil diperbarui.',
            'shop' => $shop->fresh(),
        ]);
    }

    public function updatePublicContact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'public_contact' => ['nullable', 'string', 'max:100'],
        ]);
        $shop = $request->user()->shop;

        if (! $shop) {
            return response()->json(['message' => 'Toko belum tersedia.'], 404);
        }

        $contact = trim((string) ($validated['public_contact'] ?? ''));
        $shop->forceFill([
            'public_contact' => $contact !== '' ? $contact : null,
        ])->save();

        return response()->json([
            'message' => 'Kontak publik toko berhasil diperbarui.',
            'public_contact' => $shop->public_contact,
        ]);
    }

    public function updatePayoutAccount(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;

        if (! $shop) {
            return response()->json(['message' => 'Toko belum tersedia.'], 404);
        }

        $hasExistingAccount = $shop->payoutAccount()->exists();

        $validated = $request->validate([
            'bank_code' => ['required', 'string', Rule::in(self::PAYOUT_DESTINATION_CODES)],
            'account_holder' => ['required', 'string', 'max:100'],
            'account_number' => $this->payoutAccountNumberRules($request->input('bank_code')),
            'current_password' => $hasExistingAccount
                ? ['required', 'string']
                : ['nullable', 'string'],
        ]);

        if (
            $hasExistingAccount &&
            ! Hash::check($validated['current_password'], $request->user()->password)
        ) {
            throw ValidationException::withMessages([
                'current_password' => ['Password akun tidak sesuai.'],
            ]);
        }

        $shop->payoutAccount()->updateOrCreate(
            ['shop_id' => $shop->id],
            [
                'bank_code' => $validated['bank_code'],
                'account_holder' => trim($validated['account_holder']),
                'account_number' => $validated['account_number'],
            ]
        );

        return response()->json([
            'message' => 'Rekening pencairan berhasil disimpan.',
            'payout_account' => $this->maskedPayoutAccount($shop->payoutAccount()->firstOrFail()),
        ]);
    }

    private function maskedPayoutAccount(SellerPayoutAccount $account): array
    {
        $number = $account->account_number;

        return [
            'bank_code' => $account->bank_code,
            'account_holder' => $account->account_holder,
            'masked_account_number' => str_repeat('*', max(0, strlen($number) - 4)).substr($number, -4),
        ];
    }

    private function payoutAccountNumberRules(mixed $bankCode): array
    {
        if (in_array($bankCode, self::EWALLET_CODES, true)) {
            return ['required', 'string', 'regex:/^(?:62|08)[0-9]{7,12}$/'];
        }

        return ['required', 'string', 'regex:/^[0-9]{6,30}$/'];
    }
}
