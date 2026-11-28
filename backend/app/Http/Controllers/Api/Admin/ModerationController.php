<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\SuspensionAppeal;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ModerationController extends Controller
{
    public function users(): JsonResponse
    {
        return response()->json(
            User::query()
                ->where('role', 'member')
                ->with('shop:id,user_id,name,slug,status,suspended_at')
                ->latest()
                ->paginate(20)
        );
    }

    public function shops(): JsonResponse
    {
        return response()->json(
            Shop::query()
                ->with('user:id,name,email,role,status')
                ->latest()
                ->paginate(20)
        );
    }

    public function reasonTemplates(): JsonResponse
    {
        return response()->json(config('moderation.suspension_reasons'));
    }

    public function suspendUser(Request $request, int $userId): JsonResponse
    {
        $reason = $this->validatedSuspensionReason($request, 'users');

        $result = DB::transaction(function () use ($request, $userId, $reason) {
            $user = User::query()->lockForUpdate()->findOrFail($userId);

            if ($user->role !== 'member') {
                return 'admin_account';
            }

            if ($user->status !== 'active' || $user->suspended_at) {
                return 'not_active';
            }

            $user->forceFill([
                'status' => 'suspended',
                'suspended_at' => now(),
                'suspended_by' => $request->user()->id,
                'suspension_reason' => $reason['text'],
                'suspension_reason_code' => $reason['code'],
            ])->save();

            $shops = Shop::query()
                ->where('user_id', $user->id)
                ->whereNull('suspended_at')
                ->lockForUpdate()
                ->get();

            foreach ($shops as $shop) {
                $previousStatus = $shop->status;
                $shop->forceFill([
                    'status' => 'suspended',
                    'suspended_at' => now(),
                    'suspended_by' => $request->user()->id,
                    'suspension_reason' => 'Akun pemilik ditangguhkan: '.$reason['text'],
                    'suspension_reason_code' => $reason['code'],
                    'suspended_from_status' => $previousStatus,
                    'suspended_due_to_user' => true,
                ])->save();
            }

            $user->tokens()->delete();

            return 'success';
        });

        if ($result === 'admin_account') {
            return response()->json(['message' => 'Akun administrator tidak dapat ditangguhkan melalui fitur ini.'], 403);
        }

        if ($result === 'not_active') {
            return response()->json(['message' => 'Akun tidak aktif atau sudah ditangguhkan.'], 409);
        }

        return response()->json(['message' => 'Akun dan toko milik pengguna berhasil ditangguhkan.']);
    }

    public function restoreUser(Request $request, int $userId): JsonResponse
    {
        $result = DB::transaction(function () use ($userId) {
            $user = User::query()->lockForUpdate()->findOrFail($userId);

            if ($user->role !== 'member') {
                return 'admin_account';
            }

            if ($user->status !== 'suspended' || ! $user->suspended_at) {
                return 'not_suspended';
            }

            $user->forceFill([
                'status' => 'active',
                'suspended_at' => null,
                'suspended_by' => null,
                'suspension_reason' => null,
                'suspension_reason_code' => null,
            ])->save();

            $shops = Shop::query()
                ->where('user_id', $user->id)
                ->where('suspended_due_to_user', true)
                ->whereNotNull('suspended_at')
                ->lockForUpdate()
                ->get();

            foreach ($shops as $shop) {
                $shop->forceFill([
                    'status' => $shop->suspended_from_status ?? 'active',
                    'suspended_at' => null,
                    'suspended_due_to_user' => false,
                    'suspended_from_status' => null,
                    'suspended_by' => null,
                    'suspension_reason' => null,
                    'suspension_reason_code' => null,
                ])->save();
            }

            SuspensionAppeal::query()
                ->where('user_id', $user->id)
                ->where('target_type', 'user')
                ->where('status', 'submitted')
                ->update(['status' => 'resolved', 'updated_at' => now()]);

            return 'success';
        });

        if ($result === 'admin_account') {
            return response()->json(['message' => 'Pemulihan akun administrator tidak tersedia di sini.'], 403);
        }

        if ($result === 'not_suspended') {
            return response()->json(['message' => 'Akun ini tidak sedang ditangguhkan.'], 409);
        }

        return response()->json(['message' => 'Akun dan toko yang ikut ditangguhkan berhasil dipulihkan.']);
    }

    public function suspendShop(Request $request, int $shopId): JsonResponse
    {
        $reason = $this->validatedSuspensionReason($request, 'shops');

        $result = DB::transaction(function () use ($request, $shopId, $reason) {
            $shop = Shop::query()->lockForUpdate()->findOrFail($shopId);

            if ($shop->suspended_at) {
                return 'already_suspended';
            }

            if ($shop->status !== 'active') {
                return 'not_active';
            }

            $previousStatus = $shop->status;
            $shop->forceFill([
                'status' => 'suspended',
                'suspended_at' => now(),
                'suspended_by' => $request->user()->id,
                'suspension_reason' => $reason['text'],
                'suspension_reason_code' => $reason['code'],
                'suspended_from_status' => $previousStatus,
                'suspended_due_to_user' => false,
            ])->save();

            return 'success';
        });

        if ($result === 'already_suspended') {
            return response()->json(['message' => 'Toko sudah ditangguhkan.'], 409);
        }

        if ($result === 'not_active') {
            return response()->json(['message' => 'Hanya toko yang sudah disetujui yang dapat ditangguhkan.'], 409);
        }

        return response()->json(['message' => 'Toko berhasil ditangguhkan.']);
    }

    public function restoreShop(int $shopId): JsonResponse
    {
        $result = DB::transaction(function () use ($shopId) {
            $shop = Shop::query()->lockForUpdate()->findOrFail($shopId);

            if (! $shop->suspended_at) {
                return 'not_suspended';
            }

            if ($shop->suspended_due_to_user) {
                return 'account_suspended';
            }

            $shop->forceFill([
                'status' => $shop->suspended_from_status ?? 'active',
                'suspended_at' => null,
                'suspended_from_status' => null,
                'suspended_by' => null,
                'suspension_reason' => null,
                'suspension_reason_code' => null,
                'suspended_due_to_user' => false,
            ])->save();

            SuspensionAppeal::query()
                ->where('shop_id', $shop->id)
                ->where('target_type', 'shop')
                ->where('status', 'submitted')
                ->update(['status' => 'resolved', 'updated_at' => now()]);

            return 'success';
        });

        if ($result === 'not_suspended') {
            return response()->json(['message' => 'Toko ini tidak sedang ditangguhkan.'], 409);
        }

        if ($result === 'account_suspended') {
            return response()->json(['message' => 'Pulihkan akun pemilik terlebih dahulu untuk memulihkan toko ini.'], 409);
        }

        return response()->json(['message' => 'Toko berhasil dipulihkan.']);
    }

    private function validatedSuspensionReason(Request $request, string $target): array
    {
        $templates = config("moderation.suspension_reasons.{$target}", []);
        $validated = $request->validate([
            'reason_code' => ['required', 'string', Rule::in(array_keys($templates))],
            'reason_detail' => ['nullable', 'string', 'min:10', 'max:1000'],
        ]);
        $detail = trim((string) ($validated['reason_detail'] ?? ''));

        if ($validated['reason_code'] === 'other' && $detail === '') {
            throw ValidationException::withMessages([
                'reason_detail' => ['Rincian wajib diisi untuk alasan lainnya.'],
            ]);
        }

        $text = $templates[$validated['reason_code']];
        if ($detail !== '') {
            $text .= ' Rincian admin: '.$detail;
        }

        return [
            'code' => $validated['reason_code'],
            'text' => $text,
        ];
    }
}
