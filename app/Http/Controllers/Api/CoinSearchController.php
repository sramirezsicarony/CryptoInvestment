<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchCoinsRequest;
use App\Http\Resources\CoinResource;
use App\Models\Cryptocurrency;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * F1: búsqueda en el catálogo local (0 créditos).
 */
class CoinSearchController extends Controller
{
    private const LIMIT = 10;

    public function __invoke(SearchCoinsRequest $request): AnonymousResourceCollection
    {
        $coins = Cryptocurrency::query()
            ->search($request->string('q')->toString())
            ->with('watchlistItem')
            ->limit(self::LIMIT)
            ->get();

        return CoinResource::collection($coins);
    }
}
