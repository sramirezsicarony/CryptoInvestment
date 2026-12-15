<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WatchlistItemResource;
use App\Services\SystemStatusService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * F3/F4: datos del tablero para el polling del navegador.
 *
 * Lee solo de la base de datos y la caché: el número de pestañas abiertas
 * no afecta el consumo de créditos de CoinMarketCap.
 */
class QuoteController extends Controller
{
    public function __invoke(SystemStatusService $status): AnonymousResourceCollection
    {
        return WatchlistItemResource::collection(WatchlistController::itemsWithQuotes())
            ->additional(['meta' => $status->dashboardMeta()]);
    }
}
