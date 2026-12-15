<?php

namespace App\Models;

use Database\Factories\CryptocurrencyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Moneda del catálogo de CoinMarketCap.
 *
 * @property int $id
 * @property int $cmc_id
 * @property string $name
 * @property string $symbol
 * @property string $slug
 * @property int|null $cmc_rank
 * @property string|null $logo_url
 * @property bool $is_active
 */
#[Fillable(['cmc_id', 'name', 'symbol', 'slug', 'cmc_rank', 'logo_url', 'is_active'])]
class Cryptocurrency extends Model
{
    /** @use HasFactory<CryptocurrencyFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cmc_id' => 'integer',
            'cmc_rank' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Ítem de la lista de seguimiento, si la moneda está siendo seguida.
     *
     * @return HasOne<WatchlistItem, $this>
     */
    public function watchlistItem(): HasOne
    {
        return $this->hasOne(WatchlistItem::class);
    }

    /**
     * Historial de precios guardado por el sistema.
     *
     * @return HasMany<PriceSnapshot, $this>
     */
    public function priceSnapshots(): HasMany
    {
        return $this->hasMany(PriceSnapshot::class);
    }

    /**
     * Snapshot más reciente según la hora del dato en CoinMarketCap.
     *
     * @return HasOne<PriceSnapshot, $this>
     */
    public function latestSnapshot(): HasOne
    {
        return $this->hasOne(PriceSnapshot::class)->latestOfMany('quoted_at');
    }
}
