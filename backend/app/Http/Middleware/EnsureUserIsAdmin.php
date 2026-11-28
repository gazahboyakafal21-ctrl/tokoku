<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user() || $request->user()->role !== 'admin' || $request->user()->status !== 'active') {
            return response()->json([
                'message' => 'Akses khusus administrator.',
            ], 403);
        }

        return $next($request);
    }
}
