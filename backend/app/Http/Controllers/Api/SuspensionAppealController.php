<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\SuspensionAppeal;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SuspensionAppealController extends Controller
{
    public function submitSuspendedAccount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'message' => ['required', 'string', 'min:20', 'max:2000'],
        ]);

        $user = User::query()
            ->where('email', strtolower($validated['email']))
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'Email atau password salah.'], 401);
        }

        $result = DB::transaction(function () use ($user, $validated) {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($lockedUser->status !== 'suspended' || ! $lockedUser->suspended_at) {
                return 'not_suspended';
            }

            $existingAppeal = SuspensionAppeal::query()
                ->where('user_id', $lockedUser->id)
                ->where('target_type', 'user')
                ->where('status', 'submitted')
                ->exists();

            if ($existingAppeal) {
                return 'already_submitted';
            }

            return SuspensionAppeal::query()->create([
                'user_id' => $lockedUser->id,
                'target_type' => 'user',
                'suspension_reason' => $lockedUser->suspension_reason ?? '',
                'message' => trim($validated['message']),
                'status' => 'submitted',
            ]);
        });

        if ($result === 'not_suspended') {
            return response()->json(['message' => 'Akun ini tidak sedang ditangguhkan.'], 409);
        }

        if ($result === 'already_submitted') {
            return response()->json([
                'message' => 'Permohonan banding akun sudah tercatat dan menunggu peninjauan.',
                'appeal_submitted' => true,
            ], 409);
        }

        return response()->json([
            'message' => 'Sanggahan akun berhasil dikirim dan menunggu peninjauan administrator.',
            'appeal_submitted' => true,
        ], 201);
    }

    public function submitSuspendedShop(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:20', 'max:2000'],
        ]);

        $user = $request->user();
        $result = DB::transaction(function () use ($user, $validated) {
            $shop = Shop::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $shop) {
                return 'shop_missing';
            }

            if (! $shop->suspended_at || $shop->suspended_due_to_user) {
                return 'not_eligible';
            }

            $existingAppeal = SuspensionAppeal::query()
                ->where('shop_id', $shop->id)
                ->where('target_type', 'shop')
                ->where('status', 'submitted')
                ->exists();

            if ($existingAppeal) {
                return 'already_submitted';
            }

            return SuspensionAppeal::query()->create([
                'user_id' => $user->id,
                'shop_id' => $shop->id,
                'target_type' => 'shop',
                'suspension_reason' => $shop->suspension_reason ?? '',
                'message' => trim($validated['message']),
                'status' => 'submitted',
            ]);
        });

        if ($result === 'shop_missing') {
            return response()->json(['message' => 'Toko tidak ditemukan.'], 404);
        }

        if ($result === 'not_eligible') {
            return response()->json([
                'message' => 'Toko ini tidak dapat mengajukan banding terpisah dari status akun pemilik.',
            ], 409);
        }

        if ($result === 'already_submitted') {
            return response()->json([
                'message' => 'Permohonan banding toko sudah tercatat dan menunggu peninjauan.',
                'appeal_submitted' => true,
            ], 409);
        }

        return response()->json([
            'message' => 'Sanggahan toko berhasil dikirim dan menunggu peninjauan administrator.',
            'appeal_submitted' => true,
        ], 201);
    }
}
