<?php

namespace App\Services;

use App\Models\Cryptocurrency;
use App\Services\CoinMarketCap\CoinMarketCapClient;
use App\Services\CoinMarketCap\Data\CoinMapData;

/**
 * Mantiene el catálogo local de monedas usado por la búsqueda (F1).
 */
class CoinCatalogService
{
    private const UPSERT_CHUNK = 500;

    public function __construct(private readonly CoinMarketCapClient $client) {}

    /**
     * Sincroniza el catálogo con /v1/cryptocurrency/map (0 créditos).
     *
     * Inserta las monedas nuevas y actualiza nombre, símbolo y ranking de las
     * existentes. Nunca borra: una moneda en seguimiento conserva su historial.
     *
     * @return int Cantidad de monedas recibidas.
     */
    public function sync(): int
    {
        $coins = $this->client->map();
        $now = now();

        collect($coins)
            ->map(fn (CoinMapData $coin): array => [
                'cmc_id' => $coin->cmcId,
                'name' => mb_substr($coin->name, 0, 150),
                'symbol' => mb_substr($coin->symbol, 0, 30),
                'slug' => mb_substr($coin->slug, 0, 150),
                'cmc_rank' => $coin->rank,
                'logo_url' => self::logoUrl($coin->cmcId),
                'is_active' => $coin->isActive,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->chunk(self::UPSERT_CHUNK)
            ->each(fn ($chunk) => Cryptocurrency::query()->upsert(
                $chunk->values()->all(),
                uniqueBy: ['cmc_id'],
                update: ['name', 'symbol', 'slug', 'cmc_rank', 'logo_url', 'is_active', 'updated_at'],
            ));

        return count($coins);
    }

    /**
     * URL del logo de 64 px que publica CoinMarketCap para un id.
     *
     * Es la misma URL que devuelve /v2/cryptocurrency/info (verificado), así se evita
     * gastar 1 crédito y una llamada por moneda. La interfaz muestra las iniciales si falla.
     */
    public static function logoUrl(int $cmcId): string
    {
        return "https://s2.coinmarketcap.com/static/img/coins/64x64/{$cmcId}.png";
    }
}
