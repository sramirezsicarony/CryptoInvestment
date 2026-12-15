<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SystemStatusService;
use Illuminate\Http\JsonResponse;

/**
 * RF-14: estado del sistema y uso de créditos.
 */
class StatusController extends Controller
{
    public function __invoke(SystemStatusService $status): JsonResponse
    {
        return response()->json(['data' => $status->full()]);
    }
}
