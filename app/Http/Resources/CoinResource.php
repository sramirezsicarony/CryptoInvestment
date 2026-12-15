<?php

namespace App\Http\Resources;

use App\Models\Cryptocurrency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Cryptocurrency
 */
class CoinResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'cmc_id' => $this->cmc_id,
            'name' => $this->name,
            'symbol' => $this->symbol,
            'slug' => $this->slug,
            'rank' => $this->cmc_rank,
            'logo_url' => $this->logo_url,
            'in_watchlist' => $this->when($this->relationLoaded('watchlistItem'), fn (): bool => $this->watchlistItem !== null),
        ];
    }
}
