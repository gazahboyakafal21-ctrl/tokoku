<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShopApprovalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'in:all,pending,active,rejected'],
        ]);

        $query = Shop::query()
            ->with(['user:id,name,email', 'reviewer:id,name,email']);

        $selectedStatus = $validated['status'] ?? 'pending';

        if ($selectedStatus !== 'all') {
            $query->where('status', $selectedStatus);
        }

        $shops = $query->latest()->paginate(20);

        return response()->json($shops);
    }

    public function approve(Request $request, int $shopId): JsonResponse
    {
        $shop = DB::transaction(function () use ($request, $shopId) {
            $shop = Shop::query()->lockForUpdate()->findOrFail($shopId);

            if ($shop->status !== 'pending') {
                return null;
            }

            $shop->forceFill([
                'status' => 'active',
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
                'rejection_reason' => null,
            ])->save();

            return $shop->load(['user:id,name,email', 'reviewer:id,name,email']);
        });

        if (! $shop) {
            return response()->json([
                'message' => 'Pengajuan ini sudah pernah diproses.',
            ], 409);
        }

        return response()->json([
            'message' => 'Toko berhasil disetujui.',
            'shop' => $shop,
        ]);
    }

    public function reject(Request $request, int $shopId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $shop = DB::transaction(function () use ($request, $shopId, $validated) {
            $shop = Shop::query()->lockForUpdate()->findOrFail($shopId);

            if ($shop->status !== 'pending') {
                return null;
            }

            $shop->forceFill([
                'status' => 'rejected',
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
                'rejection_reason' => $validated['reason'],
            ])->save();

            return $shop->load(['user:id,name,email', 'reviewer:id,name,email']);
        });

        if (! $shop) {
            return response()->json([
                'message' => 'Pengajuan ini sudah pernah diproses.',
            ], 409);
        }

        return response()->json([
            'message' => 'Pengajuan toko ditolak.',
            'shop' => $shop,
        ]);
    }
}
