<?php

namespace App\Http\Resources;

use App\Models\WatchlistItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fila del tablero: la moneda seguida y su última cotización guardada.
 *
 * @mixin WatchlistItem
 */
class WatchlistItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latest = $this->cryptocurrency->latestSnapshot;

        return [
            'id' => $this->id,
            'position' => $this->position,
            'added_at' => $this->created_at?->toIso8601ZuluString(),
            'coin' => new CoinResource($this->cryptocurrency),
            'quote' => $latest !== null ? new QuoteResource($latest) : null,
        ];
    }
}
