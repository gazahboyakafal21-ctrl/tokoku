<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSellerShopIsAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        $shop = $request->user()?->shop;

        if (! $shop) {
            return response()->json(['message' => 'Toko belum tersedia.'], 404);
        }

        if (! $shop->isAvailable()) {
            $suspended = $shop->suspended_at !== null;

            return response()->json([
                'message' => $suspended
                    ? 'Toko sedang ditangguhkan dan tidak dapat berjualan.'
                    : 'Toko harus disetujui dan aktif sebelum dapat berjualan.',
                'shop_status' => $shop->status,
                'suspension_reason' => $suspended ? $shop->suspension_reason : null,
            ], 403);
        }

        return $next($request);
    }
}
