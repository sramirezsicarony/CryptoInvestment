<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWatchlistItemRequest;
use App\Http\Resources\WatchlistItemResource;
use App\Models\Cryptocurrency;
use App\Models\WatchlistItem;
use App\Services\WatchlistService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * F2: lista de seguimiento persistente y compartida.
 */
class WatchlistController extends Controller
{
    public function __construct(private readonly WatchlistService $watchlist) {}

    public function index(): AnonymousResourceCollection
    {
        return WatchlistItemResource::collection(self::itemsWithQuotes());
    }

    /**
     * Agrega una moneda y devuelve su cotización actual (1 crédito).
     */
    public function store(StoreWatchlistItemRequest $request): JsonResponse
    {
        $cryptocurrency = Cryptocurrency::query()->where('cmc_id', $request->integer('cmc_id'))->firstOrFail();

        ['item' => $item, 'warnings' => $warnings] = $this->watchlist->add($cryptocurrency);

        $item->load('cryptocurrency.latestSnapshot');

        return (new WatchlistItemResource($item))
            ->additional(['warnings' => $warnings])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Precarga el historial de la moneda (~8 créditos, solo la primera vez).
     */
    public function backfill(WatchlistItem $watchlistItem): JsonResponse
    {
        $result = $this->watchlist->backfill($watchlistItem);

        return response()->json(['data' => $result + [
            'total_points' => $watchlistItem->cryptocurrency->priceSnapshots()->count(),
        ]]);
    }

    public function destroy(WatchlistItem $watchlistItem): Response
    {
        $this->watchlist->remove($watchlistItem);

        return response()->noContent();
    }

    /**
     * @return Collection<int, WatchlistItem>
     */
    public static function itemsWithQuotes(): Collection
    {
        return WatchlistItem::query()
            ->with('cryptocurrency.latestSnapshot')
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }
}
