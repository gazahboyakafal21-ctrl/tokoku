<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\SuspensionAppeal as Appeal;
use Illuminate\Http\JsonResponse;

class SuspensionAppealController extends Controller
{
    public function index(): JsonResponse
    {
        $appeals = Appeal::query()
            ->with(['user:id,name,email', 'shop:id,name,slug'])
            ->latest()
            ->paginate(20);

        return response()->json($appeals);
    }
}
