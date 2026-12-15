<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CoinHistoryRequest;
use App\Http\Resources\CoinResource;
use App\Models\Cryptocurrency;
use App\Services\PriceHistoryService;
use Illuminate\Http\JsonResponse;

/**
 * F5: historial de precios por rango, construido con los datos del propio sistema.
 */
class CoinHistoryController extends Controller
{
    public function __invoke(CoinHistoryRequest $request, Cryptocurrency $cryptocurrency, PriceHistoryService $history): JsonResponse
    {
        [$from, $to] = $request->period();
        $series = $history->series($cryptocurrency, $from, $to);

        $meta = [
            'coin' => new CoinResource($cryptocurrency),
            'from' => $from->toIso8601ZuluString(),
            'to' => $to->toIso8601ZuluString(),
            'range' => $request->input('range'),
            'timezone' => $request->displayTimezone(),
            'points' => count($series['points']),
            'total_points' => $series['total'],
            'sampled' => $series['sampled'],
        ];

        if ($series['points'] === []) {
            $meta['code'] = 'NO_DATA';
            $meta['message'] = 'No hay datos almacenados para el rango seleccionado.';
        }

        return response()->json(['data' => $series['points'], 'meta' => $meta]);
    }
}
