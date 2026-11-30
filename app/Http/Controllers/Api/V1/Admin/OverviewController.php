<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\OverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/v1/admin/overview — أرقام الرئيسية (D3.1) */
class OverviewController extends Controller
{
    public function __invoke(Request $request, OverviewService $overview): JsonResponse
    {
        return response()->json($overview->forUser($request->user()));
    }
}
