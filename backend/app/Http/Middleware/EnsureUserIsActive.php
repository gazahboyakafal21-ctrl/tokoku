<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->status !== 'active') {
            $response = [
                'message' => $user?->status === 'suspended'
                    ? 'Akun ini sedang ditangguhkan.'
                    : 'Akun ini tidak aktif.',
                'account_status' => $user?->status,
            ];
            if ($user?->status === 'suspended') {
                $response['suspension_reason'] = $user->suspension_reason;
            }

            return response()->json($response, 403);
        }

        return $next($request);
    }
}
